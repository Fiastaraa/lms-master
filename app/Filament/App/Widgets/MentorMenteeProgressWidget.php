<?php

namespace App\Filament\App\Widgets;

use App\Authorization\ActorPermission;
use App\Authorization\RoleName;
use App\Dashboards\LearningProgressStats;
use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\MentorAssignment;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Widget dashboard Mentor untuk memantau progres belajar dan nilai kuis siswa binaannya saja.
 */
class MentorMenteeProgressWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Progres & Nilai Siswa Binaan';

    /**
     * @var array<int, array{percentage: int, completed_items: int, total_items: int}>|null
     */
    private ?array $progressCache = null;

    /**
     * @var array<int, array{quiz_title: string, score: int, passed: bool}>|null
     */
    private ?array $latestQuizCache = null;

    public static function canView(): bool
    {
        $user = auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User
            && $tenant instanceof Tenant
            && $user->roleName() === RoleName::Mentor
            && ActorPermission::check($user, 'dashboard.mentee');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $user = auth()->user();
                $tenant = Filament::getTenant();

                if (! $user instanceof User || ! $tenant instanceof Tenant) {
                    return Enrollment::query()->whereRaw('0 = 1');
                }

                $menteeIds = MentorAssignment::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('mentor_id', $user->id)
                    ->select('student_id');

                return Enrollment::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('status', EnrollmentStatus::Active->value)
                    ->whereIn('student_id', $menteeIds)
                    ->with(['student:id,name,username', 'course:id,title'])
                    ->orderBy('student_id')
                    ->orderBy('course_id');
            })
            ->columns([
                Tables\Columns\TextColumn::make('student.name')
                    ->label('Siswa Binaan')
                    ->searchable(),

                Tables\Columns\TextColumn::make('student.username')
                    ->label('Username')
                    ->searchable(),

                Tables\Columns\TextColumn::make('course.title')
                    ->label('Kursus')
                    ->searchable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('progress_summary')
                    ->label('Progres')
                    ->badge()
                    ->state(function (Enrollment $record): string {
                        $row = $this->progressFor($record);

                        return $row['percentage'].'% ('.$row['completed_items'].'/'.$row['total_items'].')';
                    })
                    ->color(fn (Enrollment $record): string => $this->progressFor($record)['percentage'] >= 100 ? 'success' : 'info'),

                Tables\Columns\TextColumn::make('latest_quiz_summary')
                    ->label('Nilai Kuis Terakhir')
                    ->state(function (Enrollment $record): string {
                        $quiz = $this->latestQuizFor($record);

                        if ($quiz === null) {
                            return 'Belum ada';
                        }

                        return $quiz['score'].'% ('.($quiz['passed'] ? 'Lulus' : 'Belum Lulus').') — '.$quiz['quiz_title'];
                    })
                    ->wrap(),
            ])
            ->paginated([10, 25])
            ->emptyStateHeading('Belum ada siswa binaan')
            ->emptyStateDescription('Progres belajar siswa yang dibina akan muncul di sini setelah siswa terdaftar di kursus.');
    }

    /**
     * @return array{percentage: int, completed_items: int, total_items: int}
     */
    private function progressFor(Enrollment $record): array
    {
        $this->warmCaches();

        return $this->progressCache[(int) $record->id] ?? [
            'percentage' => 0,
            'completed_items' => 0,
            'total_items' => 0,
        ];
    }

    /**
     * @return array{quiz_title: string, score: int, passed: bool}|null
     */
    private function latestQuizFor(Enrollment $record): ?array
    {
        $this->warmCaches();

        return $this->latestQuizCache[(int) $record->id] ?? null;
    }

    private function warmCaches(): void
    {
        if ($this->progressCache !== null && $this->latestQuizCache !== null) {
            return;
        }

        $tenant = Filament::getTenant();

        if (! $tenant instanceof Tenant) {
            $this->progressCache = [];
            $this->latestQuizCache = [];

            return;
        }

        $records = $this->getTableRecords();
        /** @var Collection<int, Enrollment> $enrollments */
        $enrollments = $records instanceof Paginator
            ? collect($records->items())
            : collect($records->all());

        $stats = app(LearningProgressStats::class);
        $this->progressCache = $stats->progressForEnrollments((int) $tenant->id, $enrollments);
        $this->latestQuizCache = $stats->latestQuizzesForEnrollments((int) $tenant->id, $enrollments);
    }
}
