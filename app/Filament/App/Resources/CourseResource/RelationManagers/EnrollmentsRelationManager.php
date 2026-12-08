<?php

namespace App\Filament\App\Resources\CourseResource\RelationManagers;

use App\Authorization\ActorPermission;
use App\Authorization\RoleName;
use App\Courses\CourseEnrollment;
use App\Enums\EnrollmentStatus;
use App\Filament\Support\FormValidation;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\MentorAssignment;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantQuery;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EnrollmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'enrollments';

    protected static ?string $title = 'Siswa terdaftar';

    protected static ?string $modelLabel = 'pendaftaran';

    protected static ?string $pluralModelLabel = 'pendaftaran';

    protected static bool $isLazy = false;

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                $query->where('status', EnrollmentStatus::Active->value)->with('student');
                $actor = auth()->user();

                if ($actor instanceof User
                    && ActorPermission::check($actor, 'enrollment.view_mentee')
                    && ! ActorPermission::check($actor, 'enrollment.view')) {
                    $ids = TenantQuery::forTenant(MentorAssignment::class, (int) $actor->tenant_id)
                        ->where('mentor_id', $actor->id)
                        ->pluck('student_id');
                    $query->whereIn('student_id', $ids);
                }

                return $query;
            })
            ->columns([
                Tables\Columns\TextColumn::make('student.name')
                    ->label('Nama'),
                Tables\Columns\TextColumn::make('student.username')
                    ->label('Username')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('enrolled_at')
                    ->label('Terdaftar')
                    ->dateTime('d M Y H:i'),
            ])
            ->headerActions([
                Tables\Actions\Action::make('enroll')
                    ->label('Tambah siswa')
                    ->visible(fn (): bool => auth()->user() instanceof User && auth()->user()->can('create', Enrollment::class))
                    ->form([
                        Forms\Components\Select::make('student_ids')
                            ->label('Siswa')
                            ->multiple()
                            ->searchable()
                            ->required()
                            ->options(fn (): array => $this->studentOptions()),
                    ])
                    ->action(function (array $data): void {
                        $actor = auth()->user();
                        $course = $this->getOwnerRecord();

                        if (! $actor instanceof User || ! $course instanceof Course) {
                            return;
                        }

                        $result = FormValidation::pass(fn () => app(CourseEnrollment::class)->enrollMany(
                            $actor,
                            array_map(intval(...), $data['student_ids'] ?? []),
                            [(int) $course->id],
                        ));

                        $this->notify($result['enrolled'], $result['messages']);
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('withdraw')
                    ->label('Lepas')
                    ->color('danger')
                    ->icon('heroicon-o-user-minus')
                    ->requiresConfirmation()
                    ->modalHeading('Lepas siswa')
                    ->modalDescription('Siswa ini dilepas dari kursus. Pendaftaran ganda tidak dibuat jika didaftarkan lagi.')
                    ->visible(fn (Enrollment $record): bool => auth()->user() instanceof User && auth()->user()->can('delete', $record))
                    ->action(function (Enrollment $record): void {
                        $actor = auth()->user();

                        if ($actor instanceof User) {
                            FormValidation::pass(fn () => app(CourseEnrollment::class)->withdraw($actor, $record));
                        }
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('withdraw')
                    ->label('Lepas yang dipilih')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Lepas siswa')
                    ->modalDescription('Siswa yang dipilih dilepas dari kursus ini.')
                    ->visible(fn (): bool => $this->canWithdraw())
                    ->action(function ($records): void {
                        $actor = auth()->user();

                        if (! $actor instanceof User) {
                            return;
                        }

                        foreach ($records as $record) {
                            if ($record instanceof Enrollment) {
                                FormValidation::pass(fn () => app(CourseEnrollment::class)->withdraw($actor, $record));
                            }
                        }
                    }),
            ])
            ->emptyStateHeading('Belum ada siswa terdaftar');
    }

    /**
     * @param  list<string>  $messages
     */
    private function notify(int $enrolled, array $messages): void
    {
        $notification = Notification::make()
            ->title($enrolled === 0 ? 'Tidak ada pendaftaran baru.' : $enrolled.' pendaftaran disimpan.');

        if ($messages !== []) {
            $notification->body(implode(' ', $messages));
        }

        if ($enrolled === 0) {
            $notification->warning();
        } else {
            $notification->success();
        }

        $notification->send();
    }

    private function canWithdraw(): bool
    {
        $actor = auth()->user();

        return $actor instanceof User && ActorPermission::check($actor, 'enrollment.delete');
    }

    /**
     * @return array<int|string, string>
     */
    private function studentOptions(): array
    {
        $tenant = Filament::getTenant();
        $course = $this->getOwnerRecord();

        if (! $tenant instanceof Tenant || ! $course instanceof Course) {
            return [];
        }

        $previous = getPermissionsTeamId();
        setPermissionsTeamId($tenant->id);

        try {
            $enrolled = TenantQuery::forTenant(Enrollment::class, $tenant->id)
                ->where('course_id', $course->id)
                ->where('status', EnrollmentStatus::Active->value)
                ->pluck('student_id');

            return TenantQuery::forTenant(User::class, $tenant->id)
                ->role(RoleName::Siswa->value)
                ->when($enrolled->isNotEmpty(), fn (Builder $query) => $query->whereNotIn('id', $enrolled))
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all();
        } finally {
            setPermissionsTeamId($previous);
        }
    }
}
