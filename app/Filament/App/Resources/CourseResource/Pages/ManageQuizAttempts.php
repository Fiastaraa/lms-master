<?php

namespace App\Filament\App\Resources\CourseResource\Pages;

use App\Filament\App\Resources\CourseResource;
use App\Models\Course;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Quizzes\QuizAccess;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Resources\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Menampilkan daftar percobaan siswa untuk sebuah kuis secara read-only sesuai cakupan peran.
 */
class ManageQuizAttempts extends Page implements HasForms, HasTable
{
    use InteractsWithForms;
    use InteractsWithTable;

    protected static string $resource = CourseResource::class;

    protected static string $view = 'filament.app.resources.course.quiz-attempts';

    protected static bool $shouldRegisterNavigation = false;

    public Course $course;

    public Module $moduleRecord;

    public Quiz $quizRecord;

    public function mount(int|string $record, int|string $module, int|string $quiz): void
    {
        /** @var Course $course */
        $course = CourseResource::getEloquentQuery()->findOrFail($record);

        /** @var Module $moduleModel */
        $moduleModel = $course->modules()->findOrFail($module);

        /** @var Quiz $quizModel */
        $quizModel = $moduleModel->quizzes()->findOrFail($quiz);

        abort_unless(auth()->user()?->can('viewAttempts', $quizModel) ?? false, 403);

        $this->course = $course;
        $this->moduleRecord = $moduleModel;
        $this->quizRecord = $quizModel;
    }

    public function getTitle(): string
    {
        return 'Hasil Kuis: '.$this->quizRecord->title;
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [
            CourseResource::getUrl() => 'Kursus',
            CourseResource::getUrl('view', ['record' => $this->course]) => $this->course->title,
            CourseResource::getUrl('quizzes', [
                'record' => $this->course,
                'module' => $this->moduleRecord,
            ]) => 'Kuis: '.$this->moduleRecord->title,
            '' => 'Hasil Siswa',
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $actor = auth()->user();

                if (! $actor instanceof User) {
                    return QuizAttempt::query()->whereRaw('0 = 1');
                }

                return app(QuizAccess::class)
                    ->attemptsQuery($actor, $this->quizRecord)
                    ->with('student')
                    ->latest('started_at');
            })
            ->columns([
                Tables\Columns\TextColumn::make('student.name')
                    ->label('Siswa')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('student.username')
                    ->label('Username')
                    ->searchable(),

                Tables\Columns\TextColumn::make('score')
                    ->label('Nilai')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? 'Belum dinilai' : $state.'%')
                    ->placeholder('Belum dinilai')
                    ->sortable(),

                Tables\Columns\TextColumn::make('status_label')
                    ->label('Status')
                    ->badge()
                    ->state(fn (QuizAttempt $record): string => $record->submitted_at === null
                        ? 'Berlangsung'
                        : ($record->passed ? 'Lulus' : 'Belum Lulus'))
                    ->color(fn (string $state): string => match ($state) {
                        'Lulus' => 'success',
                        'Belum Lulus' => 'danger',
                        default => 'warning',
                    }),

                Tables\Columns\TextColumn::make('started_at')
                    ->label('Mulai')
                    ->dateTime('d M Y H:i')
                    ->sortable(),

                Tables\Columns\TextColumn::make('submitted_at')
                    ->label('Selesai')
                    ->dateTime('d M Y H:i')
                    ->placeholder('Belum selesai')
                    ->sortable(),
            ])
            ->headerActions([])
            ->actions([])
            ->bulkActions([])
            ->emptyStateHeading('Belum ada percobaan siswa')
            ->emptyStateDescription('Percobaan kuis siswa akan muncul di sini setelah siswa mulai mengerjakan kuis.');
    }
}
