<?php

namespace App\Filament\App\Resources\UserResource;

use App\Authorization\RoleName;
use App\Courses\CourseEnrollment;
use App\Filament\Support\FormValidation;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkAction;
use Illuminate\Database\Eloquent\Collection;

class EnrollInCourses
{
    public static function rowAction(): Action
    {
        return Action::make('enrollInCourse')
            ->label('Daftarkan ke kursus')
            ->icon('heroicon-o-academic-cap')
            ->visible(fn (User $record): bool => self::canEnroll() && self::isStudent($record))
            ->form([self::courseSelect()])
            ->action(function (User $record, array $data): void {
                self::enroll(collect([$record]), $data['course_ids'] ?? []);
            });
    }

    public static function bulkAction(): BulkAction
    {
        return BulkAction::make('enrollInCourses')
            ->label('Daftarkan ke kursus')
            ->icon('heroicon-o-academic-cap')
            ->visible(fn (): bool => self::canEnroll())
            ->deselectRecordsAfterCompletion()
            ->form([self::courseSelect()])
            ->action(function (Collection $records, array $data): void {
                self::enroll($records, $data['course_ids'] ?? []);
            });
    }

    private static function canEnroll(): bool
    {
        $actor = auth()->user();

        return $actor instanceof User && $actor->can('create', Enrollment::class);
    }

    private static function isStudent(User $user): bool
    {
        return $user->roles->contains(fn ($role): bool => $role->name === RoleName::Siswa->value);
    }

    private static function courseSelect(): Forms\Components\Select
    {
        return Forms\Components\Select::make('course_ids')
            ->label('Kursus')
            ->multiple()
            ->searchable()
            ->required()
            ->options(fn (): array => Course::query()
                ->orderBy('title')
                ->get()
                ->mapWithKeys(fn (Course $course): array => [
                    $course->id => $course->title.' ('.$course->status->label().')',
                ])
                ->all());
    }

    /**
     * @param  Collection<int, User>|\Illuminate\Support\Collection<int, User>  $records
     * @param  list<mixed>  $courseIds
     */
    private static function enroll(mixed $records, array $courseIds): void
    {
        $actor = auth()->user();

        if (! $actor instanceof User) {
            return;
        }

        $studentIds = [];

        foreach ($records as $record) {
            if ($record instanceof User && $record->roleName() === RoleName::Siswa) {
                $studentIds[] = (int) $record->id;
            }
        }

        if ($studentIds === []) {
            Notification::make()
                ->title('Hanya siswa yang bisa didaftarkan ke kursus.')
                ->warning()
                ->send();

            return;
        }

        $result = FormValidation::pass(fn () => app(CourseEnrollment::class)->enrollMany(
            $actor,
            $studentIds,
            array_map(intval(...), $courseIds),
        ));

        $notification = Notification::make()
            ->title($result['enrolled'] === 0 ? 'Tidak ada pendaftaran baru.' : $result['enrolled'].' pendaftaran disimpan.');

        if ($result['messages'] !== []) {
            $notification->body(implode(' ', $result['messages']));
        }

        if ($result['enrolled'] === 0) {
            $notification->warning();
        } else {
            $notification->success();
        }

        $notification->send();
    }
}
