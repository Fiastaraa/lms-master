<x-filament-panels::page>
    @livewire(\App\Filament\App\Resources\CourseResource\RelationManagers\MaterialsRelationManager::class, [
        'ownerRecord' => $this->moduleRecord,
        'pageClass' => \App\Filament\App\Resources\CourseResource\Pages\ManageMaterials::class,
    ])
</x-filament-panels::page>
