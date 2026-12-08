<?php

namespace App\Filament\App\Resources\CourseResource\Pages;

use App\Filament\App\Resources\CourseResource;
use App\Models\Course;
use App\Models\Module;
use Filament\Resources\Pages\Page;

class ManageMaterials extends Page
{
    protected static string $resource = CourseResource::class;

    protected static string $view = 'filament.app.resources.course.materials';

    protected static bool $shouldRegisterNavigation = false;

    public Course $course;

    public Module $moduleRecord;

    public function mount(int|string $record, int|string $module): void
    {
        $course = CourseResource::getEloquentQuery()->whereKey($record)->first();

        if (! $course instanceof Course) {
            abort(404);
        }

        $this->course = $course;
        $moduleRecord = Module::query()
            ->where('course_id', $course->id)
            ->whereKey($module)
            ->first();

        if (! $moduleRecord instanceof Module) {
            abort(404);
        }

        $this->moduleRecord = $moduleRecord;
        abort_unless(auth()->user()?->can('view', $moduleRecord), 403);
    }

    public function getTitle(): string
    {
        return 'Materi: '.$this->moduleRecord->title;
    }

    public function getBreadcrumb(): string
    {
        return 'Materi';
    }
}
