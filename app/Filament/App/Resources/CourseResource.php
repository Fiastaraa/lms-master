<?php

namespace App\Filament\App\Resources;

use App\Authorization\RoleName;
use App\Courses\CourseTeachers;
use App\Enums\CourseStatus;
use App\Filament\App\Resources\CourseResource\Pages;
use App\Filament\App\Resources\CourseResource\RelationManagers\EnrollmentsRelationManager;
use App\Filament\App\Resources\CourseResource\RelationManagers\ModulesRelationManager;
use App\Models\Course;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CourseCover;
use App\Tenancy\TenantQuery;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CourseResource extends Resource
{
    protected static ?string $model = Course::class;

    protected static ?string $navigationIcon = 'heroicon-o-academic-cap';

    protected static ?string $navigationLabel = 'Kursus';

    protected static ?string $modelLabel = 'kursus';

    protected static ?string $pluralModelLabel = 'kursus';

    protected static ?string $slug = 'courses';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $tenantOwnershipRelationshipName = 'tenant';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Kursus')
                ->schema([
                    Forms\Components\TextInput::make('title')
                        ->label('Judul')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\Textarea::make('description')
                        ->label('Deskripsi')
                        ->rows(4)
                        ->maxLength(10000),
                    Forms\Components\FileUpload::make('cover_path')
                        ->label('Cover')
                        ->disk(CourseCover::disk())
                        ->directory(function (): string {
                            $tenant = Filament::getTenant();

                            if ($tenant instanceof Tenant && $tenant->exists) {
                                return CourseCover::directory($tenant);
                            }

                            return CourseCover::root().'/invalid';
                        })
                        ->visibility('public')
                        ->image()
                        ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                        ->maxSize((int) config('lms.uploads.cover_max_kb'))
                        ->helperText('PNG, JPEG, atau WebP. Maksimal 2 MB. File disimpan di folder bimbel ini.'),
                    Forms\Components\Select::make('status')
                        ->label('Status')
                        ->options(self::statusOptions())
                        ->default(CourseStatus::Draft->value)
                        ->required()
                        ->native(false)
                        ->rule(Rule::enum(CourseStatus::class))
                        ->helperText('Draf tidak terlihat oleh siswa.'),
                    Forms\Components\Select::make('teacher_ids')
                        ->label('Guru yang ditugaskan')
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->options(fn (): array => self::teacherOptions())
                        ->helperText('Hanya akun dengan peran guru di bimbel ini.')
                        ->rule(function () {
                            return function (string $attribute, mixed $value, \Closure $fail): void {
                                if ($value === null || $value === []) {
                                    return;
                                }

                                if (! is_array($value)) {
                                    $fail('Hanya guru di bimbel ini yang bisa ditugaskan.');

                                    return;
                                }

                                $tenant = Filament::getTenant();

                                if (! $tenant instanceof Tenant) {
                                    $fail('Bimbel tidak aktif.');

                                    return;
                                }

                                try {
                                    $ids = app(CourseTeachers::class)->ids($value);
                                } catch (ValidationException) {
                                    $fail('Hanya guru di bimbel ini yang bisa ditugaskan.');

                                    return;
                                }

                                if (! app(CourseTeachers::class)->onlyTenantGurus((int) $tenant->id, $ids)) {
                                    $fail('Hanya guru di bimbel ini yang bisa ditugaskan.');
                                }
                            };
                        }),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('Judul')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (CourseStatus $state): string => $state->label())
                    ->color(fn (CourseStatus $state): string => $state === CourseStatus::Published ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('teachers.name')
                    ->label('Guru')
                    ->badge()
                    ->placeholder('Belum ditugaskan'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options(self::statusOptions()),
            ])
            ->defaultSort('title')
            ->recordUrl(fn (Course $record): ?string => static::canEdit($record)
                ? static::getUrl('edit', ['record' => $record])
                : (static::canView($record) ? static::getUrl('view', ['record' => $record]) : null))
            ->actions([
                Tables\Actions\ViewAction::make()->label('Lihat'),
                Tables\Actions\EditAction::make()->label('Ubah'),
                Tables\Actions\DeleteAction::make()->label('Hapus'),
            ])
            ->bulkActions([])
            ->emptyStateHeading('Belum ada kursus');
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Kursus')
                ->schema([
                    Infolists\Components\TextEntry::make('title')
                        ->label('Judul'),
                    Infolists\Components\TextEntry::make('description')
                        ->label('Deskripsi')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('status')
                        ->label('Status')
                        ->badge()
                        ->formatStateUsing(fn (CourseStatus $state): string => $state->label())
                        ->color(fn (CourseStatus $state): string => $state === CourseStatus::Published ? 'success' : 'gray'),
                    Infolists\Components\TextEntry::make('teachers.name')
                        ->label('Guru')
                        ->badge()
                        ->placeholder('Belum ditugaskan'),
                    Infolists\Components\ImageEntry::make('cover_path')
                        ->label('Cover')
                        ->disk(CourseCover::disk())
                        ->visibility('public')
                        ->height(120)
                        ->visible(fn (?Model $record): bool => $record instanceof Course && filled($record->cover_path)),
                ]),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $actor = auth()->user();

        if (! $actor instanceof User) {
            return $query->whereRaw('0 = 1');
        }

        return $query->visibleTo($actor)->with('teachers');
    }

    public static function getRelations(): array
    {
        return [
            ModulesRelationManager::class,
            EnrollmentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCourses::route('/'),
            'create' => Pages\CreateCourse::route('/create'),
            'view' => Pages\ViewCourse::route('/{record}'),
            'edit' => Pages\EditCourse::route('/{record}/edit'),
            'materials' => Pages\ManageMaterials::route('/{record}/modules/{module}/materials'),
            'quizzes' => Pages\ManageQuizzes::route('/{record}/modules/{module}/quizzes'),
            'quiz-attempts' => Pages\ManageQuizAttempts::route('/{record}/modules/{module}/quizzes/{quiz}/attempts'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        return [
            CourseStatus::Draft->value => CourseStatus::Draft->label(),
            CourseStatus::Published->value => CourseStatus::Published->label(),
        ];
    }

    /**
     * @return array<int|string, string>
     */
    public static function teacherOptions(): array
    {
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Tenant) {
            return [];
        }

        $previous = getPermissionsTeamId();
        setPermissionsTeamId($tenant->id);

        try {
            return TenantQuery::forTenant(User::class, $tenant->id)
                ->role(RoleName::Guru->value)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all();
        } finally {
            setPermissionsTeamId($previous);
        }
    }
}
