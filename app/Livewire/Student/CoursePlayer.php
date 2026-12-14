<?php

namespace App\Livewire\Student;

use App\Learning\CourseProgress;
use App\Livewire\Student\Concerns\AuthorizesStudent;
use App\Models\Course;
use App\Models\Material;
use App\Models\Module;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Halaman belajar kursus siswa: daftar modul/materi di sidebar dan penampil materi aktif.
 */
class CoursePlayer extends Component
{
    use AuthorizesStudent;

    public int $tenantId;

    public int $courseId;

    #[Url(as: 'materi', except: null)]
    public ?int $materialId = null;

    public function mount(int $tenantId, int $courseId, ?int $materialId = null): void
    {
        $this->tenantId = $tenantId;
        $this->courseId = $courseId;

        if ($materialId !== null) {
            $this->materialId = $materialId;
        }

        [$student, $course] = $this->authorizeCourse();
        $ordered = $this->orderedMaterials($course);

        if ($ordered->isEmpty()) {
            $this->materialId = null;

            return;
        }

        if ($this->materialId === null || ! $ordered->contains('id', $this->materialId)) {
            $this->materialId = $ordered->first()?->id;
        }
    }

    public function selectMaterial(int $materialId): void
    {
        [, $course] = $this->authorizeCourse();
        $ordered = $this->orderedMaterials($course);

        if ($ordered->contains('id', $materialId)) {
            $this->materialId = $materialId;
        }
    }

    public function previousMaterial(): void
    {
        $this->stepMaterial(-1);
    }

    public function nextMaterial(): void
    {
        $this->stepMaterial(1);
    }

    public function markCompleted(): void
    {
        [$student, $course] = $this->authorizeCourse();
        $ordered = $this->orderedMaterials($course);
        $activeMaterial = $ordered->firstWhere('id', $this->materialId);

        if (! $activeMaterial instanceof Material) {
            return;
        }

        app(CourseProgress::class)->markMaterialCompleted($student, $activeMaterial);
    }

    public function render(): View
    {
        [$student, $course] = $this->authorizeCourse();
        $tenant = Tenant::query()->findOrFail($this->tenantId);

        $modules = $course->modules()
            ->with(['materials', 'quizzes'])
            ->get();

        $ordered = $modules->flatMap(fn (Module $module) => $module->materials)->values();
        $activeMaterial = $ordered->firstWhere('id', $this->materialId) ?? $ordered->first();

        if ($activeMaterial instanceof Material) {
            abort_unless(Gate::forUser($student)->allows('view', $activeMaterial), 403);
            $this->materialId = $activeMaterial->id;
        } else {
            $this->materialId = null;
        }

        $activeIndex = $activeMaterial instanceof Material
            ? $ordered->search(fn (Material $item): bool => $item->id === $activeMaterial->id)
            : false;

        $previousMaterialId = is_int($activeIndex) && $activeIndex > 0
            ? $ordered->get($activeIndex - 1)?->id
            : null;

        $nextMaterialId = is_int($activeIndex) && $activeIndex < ($ordered->count() - 1)
            ? $ordered->get($activeIndex + 1)?->id
            : null;

        $progress = app(CourseProgress::class)->summary($student, $course);
        $completedMaterialIds = $progress['completed_material_ids'];
        $passedQuizIds = $progress['passed_quiz_ids'];

        return view('livewire.student.course-player', [
            'tenant' => $tenant,
            'course' => $course,
            'modules' => $modules,
            'activeMaterial' => $activeMaterial,
            'previousMaterialId' => $previousMaterialId,
            'nextMaterialId' => $nextMaterialId,
            'completedMaterialIds' => $completedMaterialIds,
            'passedQuizIds' => $passedQuizIds,
            'progress' => $progress,
        ]);
    }

    private function stepMaterial(int $offset): void
    {
        [, $course] = $this->authorizeCourse();
        $ordered = $this->orderedMaterials($course);

        if ($ordered->isEmpty()) {
            return;
        }

        $index = $ordered->search(fn (Material $item): bool => $item->id === $this->materialId);

        if (! is_int($index)) {
            $this->materialId = $ordered->first()?->id;

            return;
        }

        $target = $ordered->get($index + $offset);

        if ($target instanceof Material) {
            $this->materialId = $target->id;
        }
    }

    /**
     * @return array{0: User, 1: Course}
     */
    private function authorizeCourse(): array
    {
        $student = $this->authorizeStudent($this->tenantId);

        $course = Course::query()
            ->where('tenant_id', $this->tenantId)
            ->with(['teachers:id,name'])
            ->findOrFail($this->courseId);

        abort_unless(
            Gate::forUser($student)->allows('view', $course),
            403,
            'Kamu tidak memiliki akses ke kursus ini.'
        );

        return [$student, $course];
    }

    /**
     * @return Collection<int, Material>
     */
    private function orderedMaterials(Course $course): Collection
    {
        return $course->modules()
            ->with('materials')
            ->get()
            ->flatMap(fn (Module $module) => $module->materials)
            ->values();
    }
}
