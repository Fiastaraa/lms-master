<?php

namespace App\Filament\App\Resources\CourseResource\RelationManagers;

use App\Filament\App\Resources\CourseResource;
use App\Models\Course;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class ModulesRelationManager extends RelationManager
{
    protected static string $relationship = 'modules';

    protected static ?string $title = 'Modul';

    protected static ?string $modelLabel = 'modul';

    protected static ?string $pluralModelLabel = 'modul';

    protected static bool $isLazy = false;

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('title')
                ->label('Judul')
                ->required()
                ->maxLength(255)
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
            ])
            ->defaultSort('position')
            ->reorderable('position')
            ->paginated(false)
            ->headerActions([
                Tables\Actions\CreateAction::make()->label('Tambah modul'),
            ])
            ->actions([
                Tables\Actions\Action::make('materials')
                    ->label('Materi')
                    ->icon('heroicon-o-document-text')
                    ->url(fn (Module $record): string => CourseResource::getUrl('materials', [
                        'record' => $record->course_id,
                        'module' => $record->getKey(),
                    ])),
                Tables\Actions\Action::make('quizzes')
                    ->label('Kuis')
                    ->icon('heroicon-o-academic-cap')
                    ->visible(fn (): bool => auth()->user()?->can('viewAny', Quiz::class) ?? false)
                    ->url(fn (Module $record): string => CourseResource::getUrl('quizzes', [
                        'record' => $record->course_id,
                        'module' => $record->getKey(),
                    ])),
                Tables\Actions\EditAction::make()->label('Ubah'),
                Tables\Actions\DeleteAction::make()
                    ->label('Hapus')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus modul')
                    ->modalDescription('Materi di dalam modul ini ikut terhapus. Tindakan ini tidak bisa dibatalkan.')
                    ->modalSubmitActionLabel('Hapus modul'),
            ])
            ->bulkActions([])
            ->emptyStateHeading('Belum ada modul');
    }

    protected function canCreate(): bool
    {
        $actor = auth()->user();
        $course = $this->getOwnerRecord();

        return $actor instanceof User
            && $course instanceof Course
            && $actor->can('create', [Module::class, $course]);
    }

    protected function canReorder(): bool
    {
        $actor = auth()->user();
        $course = $this->getOwnerRecord();

        return $actor instanceof User
            && $course instanceof Course
            && $actor->can('reorder', [Module::class, $course]);
    }
}
