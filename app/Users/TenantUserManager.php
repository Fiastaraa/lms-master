<?php

namespace App\Users;

use App\Authorization\RoleGrant;
use App\Authorization\RoleName;
use App\Models\MentorAssignment;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SetPasswordNotification;
use App\Quota\StudentQuota;
use App\Rules\Username;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TenantUserManager
{
    public function __construct(
        private StudentQuota $quota,
        private RoleGrant $roles,
        private InitialPassword $passwords,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(User $actor, Tenant $tenant, array $input): ProvisionedUser
    {
        return $this->save($actor, $tenant, null, $input);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(User $actor, User $subject, array $input): ProvisionedUser
    {
        $tenant = $subject->tenant;

        if (! $tenant instanceof Tenant) {
            throw ValidationException::withMessages([
                'tenant' => 'Pengguna ini tidak punya bimbel.',
            ]);
        }

        return $this->save($actor, $tenant, $subject, $input);
    }

    public function resetPassword(User $actor, User $subject, ?string $password, bool $generate): string
    {
        if (! Gate::forUser($actor)->allows('resetPassword', $subject)) {
            throw ValidationException::withMessages([
                'password' => 'Kamu tidak boleh mengatur ulang kata sandi akun ini.',
            ]);
        }

        $plain = $generate ? $this->passwords->generate() : (string) $password;

        Validator::make(
            ['password' => $plain],
            ['password' => ['required', 'string', 'min:8']],
            ['password.min' => 'Kata sandi minimal 8 karakter.', 'password.required' => 'Kata sandi wajib diisi.'],
        )->validate();

        $subject->forceFill(['password' => $plain])->save();

        return $plain;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function save(User $actor, Tenant $tenant, ?User $subject, array $input): ProvisionedUser
    {
        $this->assertSameTenant($actor, $tenant, $subject);

        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($tenant->id);
        auth()->user()?->unsetRelation('roles');
        auth()->user()?->unsetRelation('permissions');

        try {
            return $this->saveInsideTenant($actor, $tenant, $subject, $input);
        } finally {
            setPermissionsTeamId($previousTeam);
            auth()->user()?->unsetRelation('roles');
            auth()->user()?->unsetRelation('permissions');
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function saveInsideTenant(User $actor, Tenant $tenant, ?User $subject, array $input): ProvisionedUser
    {
        if ($subject instanceof User && ! Gate::forUser($actor)->allows('update', $subject)) {
            throw ValidationException::withMessages([
                'role' => 'Kamu tidak boleh mengubah pengguna ini.',
            ]);
        }

        $input = $this->normalize($input, $subject);
        $role = $this->roleFrom($input);
        $ability = $subject instanceof User ? 'update' : 'create';
        $this->roles->assert($actor, $role, $ability);

        $mode = $this->passwordMode($input, $subject);
        $this->assertPasswordMode($mode, $role, $input['email'] ?? null, $subject === null);

        $validator = Validator::make($input, $this->rules($tenant, $role, $mode, $subject), $this->messages());
        $validator->validate();

        $active = $this->activeFlag($input, $subject);
        $plain = $this->plainPassword($mode, $input, $subject === null);

        try {
            $user = DB::transaction(function () use ($actor, $tenant, $subject, $input, $role, $active, $plain): User {
                Tenant::query()->whereKey($tenant->id)->lockForUpdate()->first();

                $additional = (! $this->holdsSeat($subject) && $role === RoleName::Siswa && $active) ? 1 : 0;
                $this->quota->assertCanActivate($tenant, $additional);

                $attributes = [
                    'tenant_id' => $tenant->id,
                    'name' => $input['name'],
                    'username' => $input['username'],
                    'email' => $input['email'],
                    'is_active' => $active,
                ];

                if ($plain !== null) {
                    $attributes['password'] = $plain;
                }

                if ($subject instanceof User) {
                    if ($plain === null) {
                        unset($attributes['password']);
                    }
                    $subject->fill($attributes);
                    $subject->save();
                    $user = $subject;
                } else {
                    $user = User::query()->create($attributes);
                }

                $user->syncTenantRole($role);
                $this->syncAssignments($actor, $tenant, $user, $role, $input);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'username' => 'Username atau email ini sudah dipakai di bimbel ini.',
            ]);
        }

        $invited = false;

        if ($subject === null && $mode === PasswordSetup::Invite && $user->email !== null) {
            $token = Password::broker()->createToken($user);
            $user->notify(new SetPasswordNotification($token, $role->label()));
            $invited = true;
        }

        return new ProvisionedUser(
            user: $user,
            plainPassword: $subject === null && $mode === PasswordSetup::Generate ? $plain : null,
            invitationSent: $invited,
        );
    }

    private function assertSameTenant(User $actor, Tenant $tenant, ?User $subject): void
    {
        if ((int) $actor->tenant_id !== (int) $tenant->id) {
            throw ValidationException::withMessages([
                'tenant' => 'Kamu hanya bisa mengelola pengguna di bimbelmu.',
            ]);
        }

        if ($subject instanceof User && (int) $subject->tenant_id !== (int) $tenant->id) {
            throw ValidationException::withMessages([
                'tenant' => 'Pengguna itu bukan anggota bimbel ini.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function normalize(array $input, ?User $subject): array
    {
        unset($input['tenant_id']);

        if (($input['account_kind'] ?? null) === 'siswa') {
            $input['role'] = RoleName::Siswa->value;
        }

        unset($input['account_kind']);

        if (array_key_exists('name', $input) || $subject === null) {
            $input['name'] = trim((string) ($input['name'] ?? ''));
        }

        if (array_key_exists('username', $input) || $subject === null) {
            $input['username'] = blank($input['username'] ?? null)
                ? null
                : Username::normalizeLogin((string) $input['username']);
        } elseif ($subject instanceof User) {
            $input['username'] = $subject->username;
        }

        if (array_key_exists('email', $input) || $subject === null) {
            $input['email'] = blank($input['email'] ?? null)
                ? null
                : mb_strtolower(trim((string) $input['email']));
        } elseif ($subject instanceof User) {
            $input['email'] = $subject->email;
        }

        if (! array_key_exists('role', $input) && $subject instanceof User) {
            $input['role'] = $subject->roleName()?->value;
        }

        return $input;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function roleFrom(array $input): RoleName
    {
        $role = RoleName::tryFrom((string) ($input['role'] ?? ''));

        if (! $role instanceof RoleName) {
            throw ValidationException::withMessages([
                'role' => 'Peran wajib dipilih.',
            ]);
        }

        return $role;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function passwordMode(array $input, ?User $subject): ?PasswordSetup
    {
        if ($subject instanceof User) {
            return null;
        }

        $mode = PasswordSetup::tryFrom((string) ($input['password_mode'] ?? PasswordSetup::Set->value));

        if (! $mode instanceof PasswordSetup) {
            throw ValidationException::withMessages([
                'password_mode' => 'Cara mengatur kata sandi tidak dikenal.',
            ]);
        }

        return $mode;
    }

    private function assertPasswordMode(?PasswordSetup $mode, RoleName $role, ?string $email, bool $creating): void
    {
        if (! $creating || ! $mode instanceof PasswordSetup) {
            return;
        }

        if ($mode === PasswordSetup::Invite && $role === RoleName::Siswa) {
            throw ValidationException::withMessages([
                'password_mode' => 'Siswa tidak menerima undangan email. Tentukan atau buat kata sandi.',
            ]);
        }

        if ($mode === PasswordSetup::Invite && $email === null) {
            throw ValidationException::withMessages([
                'email' => 'Undangan email butuh alamat email.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(Tenant $tenant, RoleName $role, ?PasswordSetup $mode, ?User $subject): array
    {
        $username = [
            $role === RoleName::Siswa ? 'required' : 'nullable',
            'string',
            'max:30',
            new Username,
            Rule::unique('users', 'username')->where(fn ($query) => $query->where('tenant_id', $tenant->id))->ignore($subject?->id),
        ];

        $email = [
            $role === RoleName::Siswa ? 'nullable' : 'required',
            'string',
            'email',
            'max:255',
            Rule::unique('users', 'email')->where(fn ($query) => $query->where('tenant_id', $tenant->id))->ignore($subject?->id),
        ];

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'username' => $username,
            'email' => $email,
            'is_active' => ['nullable', 'boolean'],
        ];

        if ($subject === null && $mode === PasswordSetup::Set) {
            $rules['password'] = ['required', 'string', 'min:8', 'confirmed'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'name.required' => 'Nama wajib diisi.',
            'username.required' => 'Username siswa wajib diisi.',
            'username.unique' => 'Username ini sudah dipakai di bimbel ini.',
            'email.required' => 'Email staf wajib diisi.',
            'email.email' => 'Email tidak valid.',
            'email.unique' => 'Email ini sudah dipakai di bimbel ini.',
            'password.required' => 'Isi kata sandi, atau pilih cara lain.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function activeFlag(array $input, ?User $subject): bool
    {
        if (! array_key_exists('is_active', $input)) {
            return $subject?->is_active ?? true;
        }

        $parsed = filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $parsed ?? true;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function plainPassword(?PasswordSetup $mode, array $input, bool $creating): ?string
    {
        if (! $creating || ! $mode instanceof PasswordSetup) {
            return null;
        }

        return match ($mode) {
            PasswordSetup::Set => (string) ($input['password'] ?? ''),
            PasswordSetup::Generate => $this->passwords->generate(),
            PasswordSetup::Invite => Str::password(40),
        };
    }

    private function holdsSeat(?User $user): bool
    {
        return $user instanceof User
            && $user->exists
            && $user->is_active
            && $user->roleName() === RoleName::Siswa;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function syncAssignments(User $actor, Tenant $tenant, User $user, RoleName $role, array $input): void
    {
        if ($role !== RoleName::Mentor) {
            MentorAssignment::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->where('mentor_id', $user->id)
                ->delete();
        }

        if ($role !== RoleName::Siswa) {
            MentorAssignment::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->where('student_id', $user->id)
                ->delete();

            return;
        }

        if (! array_key_exists('mentor_ids', $input)) {
            return;
        }

        $ids = collect($input['mentor_ids'] ?? [])
            ->filter(fn (mixed $id): bool => $id !== null && $id !== '')
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        if ($ids->contains($user->id)) {
            throw ValidationException::withMessages([
                'mentor_ids' => 'Siswa tidak bisa menjadi mentor dirinya sendiri.',
            ]);
        }

        $current = MentorAssignment::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('student_id', $user->id)
            ->pluck('mentor_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->sort()
            ->values();

        $next = $ids->sort()->values();

        if ($current->all() === $next->all()) {
            return;
        }

        $canChange = $current->isEmpty()
            ? Gate::forUser($actor)->allows('create', MentorAssignment::class)
            : Gate::forUser($actor)->allows('update', new MentorAssignment([
                'tenant_id' => $tenant->id,
                'mentor_id' => (int) $current->first(),
                'student_id' => $user->id,
            ]));

        if (! $canChange) {
            throw ValidationException::withMessages([
                'mentor_ids' => 'Kamu tidak boleh mengubah penugasan mentor.',
            ]);
        }

        $found = User::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->whereIn('id', $next->all())
            ->role(RoleName::Mentor->value)
            ->pluck('id');

        if ($found->count() !== $next->count()) {
            throw ValidationException::withMessages([
                'mentor_ids' => 'Mentor harus akun mentor di bimbel yang sama.',
            ]);
        }

        MentorAssignment::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('student_id', $user->id)
            ->delete();

        foreach ($next as $mentorId) {
            MentorAssignment::query()->create([
                'tenant_id' => $tenant->id,
                'mentor_id' => $mentorId,
                'student_id' => $user->id,
            ]);
        }
    }
}
