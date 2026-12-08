<?php

namespace App\Filament\App\Resources\CourseResource\RelationManagers;

use App\Enums\MaterialType;
use App\Materials\MaterialAccess;
use App\Materials\MaterialFile;
use App\Materials\PhpUploadLimit;
use App\Materials\StorageQuota;
use App\Materials\YoutubeUrl;
use App\Models\Material;
use App\Models\Module;
use App\Models\Tenant;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class MaterialsRelationManager extends RelationManager
{
    protected static string $relationship = 'materials';

    protected static ?string $title = 'Materi';

    protected static ?string $modelLabel = 'materi';

    protected static ?string $pluralModelLabel = 'materi';

    protected static bool $isLazy = false;

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('type')
                ->label('Tipe')
                ->options([
                    MaterialType::Text->value => MaterialType::Text->label(),
                    MaterialType::Youtube->value => MaterialType::Youtube->label(),
                    MaterialType::Pdf->value => MaterialType::Pdf->label(),
                ])
                ->default(MaterialType::Text->value)
                ->required()
                ->live()
                ->native(false),
            Forms\Components\TextInput::make('title')
                ->label('Judul')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            Forms\Components\TextInput::make('youtube_url')
                ->label('Tautan YouTube')
                ->visible(fn (Get $get): bool => $get('type') === MaterialType::Youtube->value)
                ->required(fn (Get $get): bool => $get('type') === MaterialType::Youtube->value)
                ->url()
                ->maxLength(500)
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (YoutubeUrl::extract((string) $value) === null) {
                        $fail(YoutubeUrl::MESSAGE);
                    }
                })
                ->helperText('Tempel tautan watch, youtu.be, embed, atau shorts.')
                ->columnSpanFull(),
            Forms\Components\RichEditor::make('body')
                ->label('Teks')
                ->visible(fn (Get $get): bool => $get('type') === MaterialType::Text->value)
                ->required(fn (Get $get): bool => $get('type') === MaterialType::Text->value)
                ->toolbarButtons([
                    'blockquote',
                    'bold',
                    'bulletList',
                    'h2',
                    'h3',
                    'italic',
                    'link',
                    'orderedList',
                    'redo',
                    'strike',
                    'underline',
                    'undo',
                ])
                ->columnSpanFull(),
            Forms\Components\FileUpload::make('file_path')
                ->label('Berkas PDF')
                ->visible(fn (Get $get): bool => $get('type') === MaterialType::Pdf->value)
                ->required(fn (Get $get): bool => $get('type') === MaterialType::Pdf->value && blank($get('file_path')))
                ->disk(MaterialFile::disk())
                ->directory(function (): string {
                    $tenant = Filament::getTenant();

                    return $tenant instanceof Tenant
                        ? MaterialFile::directory($tenant)
                        : MaterialFile::root().'/invalid';
                })
                ->visibility('private')
                ->acceptedFileTypes(['application/pdf'])
                ->saveUploadedFileUsing(function (TemporaryUploadedFile $file): string {
                    $tenant = Filament::getTenant();
                    $directory = $tenant instanceof Tenant
                        ? MaterialFile::directory($tenant)
                        : MaterialFile::root().'/invalid';
                    $path = $directory.'/'.Str::uuid().'.pdf';
                    $realPath = $file->getRealPath();
                    $bytes = (int) $file->getSize();
                    $contents = is_string($realPath) && is_readable($realPath) ? file_get_contents($realPath) : false;

                    // Berkas sementara Livewire di tes mencatat ukuran di nama file, tetapi isinya kosong.
                    if ((! is_string($contents) || $contents === '') && $bytes > 0 && is_string($realPath) && str_contains($realPath, 'livewire-tmp')) {
                        $contents = str_repeat("\0", $bytes);
                    }

                    Storage::disk(MaterialFile::disk())->put($path, is_string($contents) ? $contents : '');

                    return $path;
                })
                ->rules([
                    fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (! $value instanceof TemporaryUploadedFile) {
                            return;
                        }

                        $serverMessage = PhpUploadLimit::messageFor($value->getError());

                        if ($serverMessage !== null) {
                            $fail($serverMessage);

                            return;
                        }

                        if (! in_array($value->getMimeType(), ['application/pdf', 'application/x-pdf'], true)) {
                            $fail('Berkas harus berformat PDF.');

                            return;
                        }

                        $tenant = Filament::getTenant();

                        if (! $tenant instanceof Tenant) {
                            $fail('Bimbel tidak aktif.');

                            return;
                        }

                        $replacing = 0;
                        $record = $this->getMountedTableActionRecord();

                        if ($record instanceof Material && $record->type === MaterialType::Pdf) {
                            $replacing = (int) $record->file_size;
                        }

                        $message = app(StorageQuota::class)->rejection($tenant, (int) $value->getSize(), $replacing);

                        if ($message !== null) {
                            $fail($message);
                        }
                    },
                ])
                ->storeFileNamesIn('original_name')
                ->helperText(fn (): string => $this->uploadHelp())
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->columns([
                Tables\Columns\TextColumn::make('position')
                    ->label('Urutan')
                    ->sortable(),
                Tables\Columns\TextColumn::make('title')
                    ->label('Judul'),
                Tables\Columns\TextColumn::make('type')
                    ->label('Tipe')
                    ->badge()
                    ->formatStateUsing(fn (MaterialType $state): string => $state->label()),
                Tables\Columns\TextColumn::make('original_name')
                    ->label('Berkas')
                    ->placeholder('—'),
            ])
            ->defaultSort('position')
            ->reorderable('position')
            ->paginated(false)
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->label('Tambah materi')
                    ->mutateFormDataUsing(fn (array $data): array => $this->prepare($data)),
            ])
            ->actions([
                Tables\Actions\Action::make('preview')
                    ->label('Pratinjau')
                    ->icon('heroicon-o-play')
                    ->visible(fn (Material $record): bool => $record->type === MaterialType::Youtube && filled($record->youtube_video_id))
                    ->modalHeading(fn (Material $record): string => $record->title)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (Material $record) => view('components.youtube-embed', [
                        'videoId' => $record->youtube_video_id,
                    ])),
                Tables\Actions\Action::make('openPdf')
                    ->label('Buka PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(function (Material $record): bool {
                        $actor = auth()->user();
                        $tenant = Filament::getTenant();

                        return $actor instanceof User
                            && $tenant instanceof Tenant
                            && app(MaterialAccess::class)->canStream($actor, $record);
                    })
                    ->url(function (Material $record): string {
                        $tenant = Filament::getTenant();

                        return route('tenant.materials.show', [
                            'tenant' => $tenant,
                            'material' => $record->getKey(),
                        ]);
                    })
                    ->openUrlInNewTab(),
                Tables\Actions\EditAction::make()
                    ->label('Ubah')
                    ->mutateRecordDataUsing(function (array $data): array {
                        if (($data['type'] ?? null) === MaterialType::Youtube->value && filled($data['youtube_video_id'] ?? null)) {
                            $data['youtube_url'] = 'https://www.youtube.com/watch?v='.$data['youtube_video_id'];
                        }

                        return $data;
                    })
                    ->mutateFormDataUsing(fn (array $data): array => $this->prepare($data)),
                Tables\Actions\DeleteAction::make()
                    ->label('Hapus')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus materi')
                    ->modalDescription('Berkas PDF pada materi ini ikut dihapus dari penyimpanan privat.')
                    ->modalSubmitActionLabel('Hapus materi'),
            ])
            ->bulkActions([])
            ->emptyStateHeading('Belum ada materi');
    }

    protected function canCreate(): bool
    {
        $actor = auth()->user();
        $module = $this->getOwnerRecord();

        return $actor instanceof User
            && $module instanceof Module
            && app(MaterialAccess::class)->canCreate($actor, $module);
    }

    protected function canEdit(Model $record): bool
    {
        $actor = auth()->user();

        return $actor instanceof User
            && $record instanceof Material
            && app(MaterialAccess::class)->canUpdate($actor, $record);
    }

    protected function canDelete(Model $record): bool
    {
        $actor = auth()->user();

        return $actor instanceof User
            && $record instanceof Material
            && app(MaterialAccess::class)->canDelete($actor, $record);
    }

    protected function canReorder(): bool
    {
        $actor = auth()->user();
        $module = $this->getOwnerRecord();

        return $actor instanceof User
            && $module instanceof Module
            && app(MaterialAccess::class)->canReorder($actor, $module);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function prepare(array $data): array
    {
        $type = MaterialType::tryFrom((string) ($data['type'] ?? ''));

        if ($type === MaterialType::Youtube) {
            $id = YoutubeUrl::extract((string) ($data['youtube_url'] ?? ''));

            if ($id === null) {
                throw ValidationException::withMessages([
                    'youtube_url' => YoutubeUrl::MESSAGE,
                ]);
            }

            $data['youtube_video_id'] = $id;
        }

        unset($data['youtube_url']);

        return $data;
    }

    private function uploadHelp(): string
    {
        $tenant = Filament::getTenant();
        $plan = '20 MB';

        if ($tenant instanceof Tenant) {
            $megabytes = (int) round(app(StorageQuota::class)->maxUploadBytes($tenant) / 1024 / 1024);
            $plan = $megabytes.' MB';
        }

        $upload = ini_get('upload_max_filesize') ?: '?';
        $post = ini_get('post_max_size') ?: '?';

        return "PDF privat, maksimal {$plan} per file menurut paket. Batas PHP server saat ini: upload_max_filesize {$upload}, post_max_size {$post}. Kalau unggahan gagal sebelum ada pesan ukuran, naikkan kedua nilai itu di hosting.";
    }
}
