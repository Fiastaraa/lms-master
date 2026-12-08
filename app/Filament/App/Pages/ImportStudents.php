<?php

namespace App\Filament\App\Pages;

use App\Filament\Support\ChecksPermissions;
use App\Filament\Support\FormValidation;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantLogo;
use App\Users\StudentCsvImporter;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ImportStudents extends Page implements HasForms
{
    use ChecksPermissions;
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?string $title = 'Impor siswa';

    protected static ?string $slug = 'import-students';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.app.pages.import-students';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * @var list<array{line: int, username: string|null, created: bool, message: string, password: string|null}>
     */
    public array $results = [];

    public int $createdCount = 0;

    public int $failedCount = 0;

    public static function canAccess(): bool
    {
        return static::allows('user.student.create');
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                FileUpload::make('file')
                    ->label('Berkas CSV')
                    ->disk('local')
                    ->directory(function (): string {
                        $tenant = Filament::getTenant();

                        return $tenant instanceof Tenant
                            ? 'student-imports/'.$tenant->getKey()
                            : 'student-imports/invalid';
                    })
                    ->acceptedFileTypes([
                        'text/csv',
                        'text/plain',
                        'application/csv',
                        'application/vnd.ms-excel',
                    ])
                    ->maxSize(2048)
                    ->required()
                    ->helperText('Kolom: username (wajib), name (wajib), email (boleh kosong), course (opsional, slug kursus), password (opsional). Baris tanpa username ditolak. Baris tanpa email diterima. Kata sandi kosong dibuat otomatis dan hanya ditampilkan di halaman ini. Email tidak dikirim.'),
            ])
            ->statePath('data');
    }

    public function import(): void
    {
        FormValidation::pass(function (): void {
            $tenant = Filament::getTenant();
            $actor = auth()->user();

            if (! $tenant instanceof Tenant || ! $actor instanceof User) {
                throw ValidationException::withMessages([
                    'file' => 'Bimbel tidak aktif.',
                ]);
            }

            $state = $this->form->getState();
            $path = $state['file'] ?? null;

            if (is_array($path)) {
                $path = $path[0] ?? null;
            }

            $normalized = is_string($path) ? TenantLogo::normalize($path) : null;
            $prefix = 'student-imports/'.$tenant->getKey().'/';

            if ($normalized === null || ! str_starts_with($normalized, $prefix)) {
                throw ValidationException::withMessages([
                    'file' => 'Berkas harus diunggah untuk bimbel ini.',
                ]);
            }

            try {
                $contents = Storage::disk('local')->get($normalized);

                if (! is_string($contents)) {
                    throw ValidationException::withMessages([
                        'file' => 'Berkas tidak bisa dibaca.',
                    ]);
                }

                $report = app(StudentCsvImporter::class)->import($actor, $tenant, $contents);
                $this->results = array_map(fn ($row): array => $row->toArray(), $report->rows);
                $this->createdCount = $report->createdCount();
                $this->failedCount = $report->failedCount();
            } finally {
                Storage::disk('local')->delete($normalized);
            }

            $this->form->fill();
        });
    }
}
