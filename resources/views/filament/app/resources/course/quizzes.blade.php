<x-filament-panels::page>
    @livewire(\App\Filament\App\Resources\CourseResource\RelationManagers\QuizzesRelationManager::class, [
        'ownerRecord' => $this->moduleRecord,
        'pageClass' => \App\Filament\App\Resources\CourseResource\Pages\ManageQuizzes::class,
    ])
</x-filament-panels::page>
