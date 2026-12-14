<?php

namespace App\Filament\App\Resources\CourseResource\RelationManagers;

use App\Filament\App\Resources\CourseResource;
use App\Models\Module;
use App\Models\Quiz;
use App\Quizzes\QuestionOptionWriter;
use App\Quizzes\QuizBuilder;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mengelola daftar kuis, soal pilihan ganda, dan tautan hasil siswa dalam modul.
 */
class QuizzesRelationManager extends RelationManager
{
    protected static string $relationship = 'quizzes';

    protected static ?string $title = 'Kuis';

    protected static bool $isLazy = false;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $actor = auth()->user();

        return $actor !== null
            && $actor->can('view', $ownerRecord)
            && $actor->can('viewAny', Quiz::class);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Pengaturan Kuis')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('title')
                            ->label('Judul Kuis')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('pass_score')
                            ->label('Nilai Lulus (%)')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(100)
                            ->default(75)
                            ->suffix('%')
                            ->required(),

                        Forms\Components\TextInput::make('max_attempts')
                            ->label('Maksimal Percobaan')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->nullable()
                            ->helperText('Kosongkan jika percobaan tidak dibatasi.'),

                        Forms\Components\TextInput::make('duration_minutes')
                            ->label('Durasi (Menit)')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->nullable()
                            ->helperText('Kosongkan jika tanpa batas waktu.'),
                    ]),

                Forms\Components\Repeater::make('questions')
                    ->label('Daftar Soal')
                    ->required()
                    ->minItems(1)
                    ->defaultItems(1)
                    ->reorderable()
                    ->collapsible()
                    ->cloneable()
                    ->addActionLabel('Tambah soal')
                    ->itemLabel(fn (array $state): string => filled($state['body'] ?? null)
                        ? Str::limit(trim((string) $state['body']), 60)
                        : 'Soal baru')
                    ->columnSpanFull()
                    ->schema([
                        Forms\Components\Hidden::make('id'),

                        Forms\Components\Textarea::make('body')
                            ->label('Pertanyaan')
                            ->required()
                            ->rows(3),

                        Forms\Components\Repeater::make('options')
                            ->label('Pilihan Jawaban')
                            ->required()
                            ->minItems(QuestionOptionWriter::MIN_OPTIONS)
                            ->maxItems(QuestionOptionWriter::MAX_OPTIONS)
                            ->defaultItems(4)
                            ->reorderable(false)
                            ->addActionLabel('Tambah pilihan')
                            ->rule(static fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                if (! is_array($value)) {
                                    $fail('Pilihan jawaban tidak valid.');

                                    return;
                                }

                                try {
                                    QuestionOptionWriter::validate($value);
                                } catch (ValidationException $exception) {
                                    $message = collect($exception->errors())->flatten()->first();
                                    $fail(is_string($message) && $message !== '' ? $message : 'Pilihan jawaban tidak valid.');
                                }
                            })
                            ->columns(12)
                            ->schema([
                                Forms\Components\TextInput::make('body')
                                    ->label('Teks Pilihan')
                                    ->required()
                                    ->maxLength(1000)
                                    ->columnSpan(9),

                                Forms\Components\Toggle::make('is_correct')
                                    ->label('Benar')
                                    ->default(false)
                                    ->inline(false)
                                    ->columnSpan(3),
                            ]),
                    ]),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('Judul Kuis')
                    ->searchable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('pass_score')
                    ->label('Nilai Lulus')
                    ->suffix('%')
                    ->sortable(),

                Tables\Columns\TextColumn::make('questions_count')
                    ->label('Soal')
                    ->counts('questions')
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('attempts_count')
                    ->label('Percobaan')
                    ->counts('attempts')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('max_attempts')
                    ->label('Maks. Coba')
                    ->placeholder('Tak terbatas'),

                Tables\Columns\TextColumn::make('duration_minutes')
                    ->label('Durasi')
                    ->suffix(' menit')
                    ->placeholder('Tanpa batas'),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->label('Buat kuis')
                    ->modalWidth('5xl')
                    ->using(function (array $data): Quiz {
                        /** @var Module $module */
                        $module = $this->getOwnerRecord();

                        return QuizBuilder::create($module, $data);
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('attempts')
                    ->label('Hasil Siswa')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->visible(fn (Quiz $record): bool => auth()->user()?->can('viewAttempts', $record) ?? false)
                    ->url(function (Quiz $record): string {
                        /** @var Module $module */
                        $module = $this->getOwnerRecord();

                        return CourseResource::getUrl('quiz-attempts', [
                            'record' => $module->course_id,
                            'module' => $module->getKey(),
                            'quiz' => $record->getKey(),
                        ]);
                    }),

                Tables\Actions\EditAction::make()
                    ->label('Ubah')
                    ->modalWidth('5xl')
                    ->mutateRecordDataUsing(fn (Quiz $record): array => QuizBuilder::toFormData($record))
                    ->using(fn (Quiz $record, array $data): Quiz => QuizBuilder::update($record, $data)),

                Tables\Actions\DeleteAction::make()
                    ->label('Hapus')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus kuis')
                    ->modalDescription('Seluruh soal, pilihan jawaban, dan riwayat percobaan siswa untuk kuis ini ikut terhapus.')
                    ->modalSubmitActionLabel('Hapus kuis'),
            ])
            ->bulkActions([])
            ->emptyStateHeading('Belum ada kuis')
            ->emptyStateDescription('Tambahkan kuis pilihan ganda untuk menguji pemahaman siswa pada modul ini.');
    }

    protected function canCreate(): bool
    {
        /** @var Module $module */
        $module = $this->getOwnerRecord();

        return auth()->user()?->can('create', [Quiz::class, $module]) ?? false;
    }

    protected function canEdit(Model $record): bool
    {
        return auth()->user()?->can('update', $record) ?? false;
    }

    protected function canDelete(Model $record): bool
    {
        return auth()->user()?->can('delete', $record) ?? false;
    }
}
