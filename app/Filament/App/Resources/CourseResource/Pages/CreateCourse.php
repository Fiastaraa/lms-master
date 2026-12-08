<?php

namespace App\Filament\App\Resources\CourseResource\Pages;

use App\Filament\App\Resources\CourseResource;
use App\Filament\App\Resources\CourseResource\SyncsCourseTeachers;
use Filament\Resources\Pages\CreateRecord;

class CreateCourse extends CreateRecord
{
    use SyncsCourseTeachers;

    protected static string $resource = CourseResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = $this->pullCourseTeachers($data);
        $data['created_by'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->storeCourseTeachers();
    }
}
