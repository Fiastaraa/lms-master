<?php

namespace App\Filament\App\Resources\CourseResource;

use App\Courses\CourseTeachers;
use App\Filament\Support\FormValidation;
use App\Models\Course;

trait SyncsCourseTeachers
{
    /**
     * @var list<int>
     */
    protected array $courseTeacherIds = [];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function pullCourseTeachers(array $data): array
    {
        $ids = $data['teacher_ids'] ?? [];
        unset($data['teacher_ids'], $data['tenant_id']);

        $this->courseTeacherIds = app(CourseTeachers::class)->ids(is_array($ids) ? $ids : []);

        return $data;
    }

    protected function storeCourseTeachers(): void
    {
        $record = $this->getRecord();

        if (! $record instanceof Course) {
            return;
        }

        FormValidation::pass(function () use ($record): void {
            app(CourseTeachers::class)->sync($record, $this->courseTeacherIds);
        });
    }
}
