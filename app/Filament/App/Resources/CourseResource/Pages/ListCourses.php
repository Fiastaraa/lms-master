<?php

namespace App\Filament\App\Resources\CourseResource\Pages;

use App\Authorization\ActorPermission;
use App\Filament\App\Resources\CourseResource;
use App\Models\User;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListCourses extends ListRecords
{
    protected static string $resource = CourseResource::class;

    public function getSubheading(): ?string
    {
        $actor = auth()->user();

        if (! $actor instanceof User) {
            return null;
        }

        if (ActorPermission::check($actor, 'course.view')) {
            return null;
        }

        if (ActorPermission::check($actor, 'course.view_assigned')) {
            return 'Hanya kursus yang ditugaskan kepada Anda.';
        }

        if (ActorPermission::check($actor, 'course.view_mentee')) {
            return 'Hanya kursus yang diikuti siswa binaan.';
        }

        return null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Buat kursus'),
        ];
    }
}
