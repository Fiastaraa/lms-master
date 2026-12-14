<?php

namespace App\Filament\App\Resources\CourseResource\Pages;

use App\Filament\App\Resources\CourseResource;
use App\Models\Course;
use App\Models\Module;
use App\Models\Quiz;
use Filament\Resources\Pages\Page;

class ManageQuizzes extends Page
{
    protected static string $resource = CourseResource::class;

    protected static string $view = 'filament.app.resources.course.quizzes';

    protected static bool $shouldRegisterNavigation = false;

    public Course $course;

    public Module $moduleRecord;

    public function mount(int|string $record, int|string $module): void
    {
        /** @var Course $course */
        $course = CourseResource::getEloquentQuery()->findOrFail($record);

        /** @var Module $moduleModel */
        $moduleModel = $course->modules()->findOrFail($module);

        abort_unless(
            (auth()->user()?->can('view', $moduleModel) ?? false)
            && (auth()->user()?->can('viewAny', Quiz::class) ?? false),
            403
        );

        $this->course = $course;
        $this->moduleRecord = $moduleModel;
    }

    public function getTitle(): string
    {
        return 'Kuis: '.$this->moduleRecord->title;
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [
            CourseResource::getUrl() => 'Kursus',
            CourseResource::getUrl('view', ['record' => $this->course]) => $this->course->title,
            '' => 'Kuis: '.$this->moduleRecord->title,
        ];
    }
}
