<?php

namespace App\Support;

use App\Auth\PermissionTeam;
use App\Authorization\RoleName;
use App\Filament\App\Resources\CourseResource\Pages\ManageMaterials;
use App\Filament\App\Resources\CourseResource\Pages\ManageQuizAttempts;
use App\Filament\App\Resources\CourseResource\Pages\ManageQuizzes;
use App\Models\Course;
use App\Models\Invoice;
use App\Models\Material;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Pages\Page as FilamentPage;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route as RouteFacade;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Setelah login, URL intended hanya dipakai jika peran dan tenant boleh membukanya.
 * Kalau tidak, pengguna kembali ke beranda perannya supaya tidak mendarat di 403.
 */
class PostLoginRedirect
{
    public function __construct(private TenantDestination $destination) {}

    public function urlAfterTenantLogin(User $user, Tenant $tenant): string
    {
        $fallback = $this->destination->urlFor($user, $tenant);
        $intended = $this->pullIntended();

        if ($intended !== null && $this->tenantAllows($user, $tenant, $intended)) {
            return $intended;
        }

        return $fallback;
    }

    public function urlAfterSuperLogin(User $user): string
    {
        $fallback = Filament::getPanel('super')->getUrl() ?? url('/super');
        $intended = $this->pullIntended();

        if ($intended !== null && $this->superAllows($user, $intended)) {
            return $intended;
        }

        return $fallback;
    }

    private function pullIntended(): ?string
    {
        $intended = session()->pull('url.intended');

        return is_string($intended) && $intended !== '' ? $intended : null;
    }

    private function tenantAllows(User $user, Tenant $tenant, string $url): bool
    {
        $route = $this->matchGetRoute($url);

        if (! $route instanceof Route) {
            return false;
        }

        $name = (string) $route->getName();

        if ($name === '' || $this->isAuthRoute($name)) {
            return false;
        }

        if (! $this->routeTenantMatches($route, $tenant) || (int) $user->tenant_id !== (int) $tenant->id) {
            return false;
        }

        if (str_starts_with($name, 'filament.app.')) {
            return $this->allowsAppPanel($user, $tenant, $route);
        }

        if (str_starts_with($name, 'tenant.')) {
            return $this->allowsStudentArea($user, $tenant, $route);
        }

        return false;
    }

    private function superAllows(User $user, string $url): bool
    {
        if (! $user->canAccessPanel(Filament::getPanel('super'))) {
            return false;
        }

        $route = $this->matchGetRoute($url);

        if (! $route instanceof Route) {
            return false;
        }

        $name = (string) $route->getName();

        if (! str_starts_with($name, 'filament.super.') || $this->isAuthRoute($name)) {
            return false;
        }

        return $this->withPanel('super', $user, null, fn (): bool => $this->allowsFilamentPage($route));
    }

    private function allowsAppPanel(User $user, Tenant $tenant, Route $route): bool
    {
        if (! $user->canAccessPanel(Filament::getPanel('app'))) {
            return false;
        }

        $name = (string) $route->getName();

        if ($name === 'filament.app.tenant' || $name === 'filament.app.pages.dashboard') {
            return true;
        }

        return $this->withPanel('app', $user, $tenant, fn (): bool => $this->allowsFilamentPage($route));
    }

    private function allowsStudentArea(User $user, Tenant $tenant, Route $route): bool
    {
        $name = (string) $route->getName();

        if ($name === 'tenant.home') {
            return $user->roleName() === RoleName::Siswa
                || $this->destination->opensStaffPanel($user);
        }

        if ($user->roleName() !== RoleName::Siswa && ! in_array($name, ['tenant.invoices.pay', 'tenant.invoices.result'], true)) {
            return false;
        }

        return $this->withPanel(null, $user, $tenant, function () use ($user, $tenant, $route, $name): bool {
            return match ($name) {
                'tenant.courses.show' => $this->studentCanViewCourse($user, $tenant, $route),
                'tenant.quizzes.show' => $this->studentCanViewQuiz($user, $tenant, $route),
                'tenant.materials.show' => $this->canStreamMaterial($user, $tenant, $route),
                'tenant.invoices.pay' => $this->canPayInvoice($user, $tenant, $route),
                'tenant.invoices.result' => $this->canViewInvoice($user, $tenant, $route),
                default => false,
            };
        });
    }

    private function allowsFilamentPage(Route $route): bool
    {
        $page = $route->getControllerClass();

        if (! is_string($page) || $page === '') {
            return false;
        }

        if ($page === Dashboard::class) {
            return true;
        }

        if (is_a($page, ResourcePage::class, true)) {
            return $this->allowsResourcePage($page, $route);
        }

        if (is_a($page, FilamentPage::class, true)) {
            return $page::canAccess();
        }

        return false;
    }

    /**
     * @param  class-string<ResourcePage>  $page
     */
    private function allowsResourcePage(string $page, Route $route): bool
    {
        $resource = $page::getResource();

        if (! $resource::canAccess()) {
            return false;
        }

        if (is_a($page, CreateRecord::class, true)) {
            return $resource::canCreate();
        }

        $record = $this->resolveResourceRecord($resource, $route);

        if ($route->parameter('record') !== null && ! $record instanceof Model) {
            return false;
        }

        if (is_a($page, EditRecord::class, true)) {
            return $record instanceof Model && $resource::canEdit($record);
        }

        if (is_a($page, ViewRecord::class, true)) {
            return $record instanceof Model && $resource::canView($record);
        }

        if ($page === ManageMaterials::class) {
            return $this->allowsManageMaterials($record, $route);
        }

        if ($page === ManageQuizzes::class) {
            return $this->allowsManageQuizzes($record, $route);
        }

        if ($page === ManageQuizAttempts::class) {
            return $this->allowsManageQuizAttempts($record, $route);
        }

        return $record instanceof Model || $route->parameter('record') === null;
    }

    /**
     * @param  class-string  $resource
     */
    private function resolveResourceRecord(string $resource, Route $route): ?Model
    {
        $key = $route->parameter('record');

        if ($key === null || ! method_exists($resource, 'resolveRecordRouteBinding')) {
            return null;
        }

        $record = $resource::resolveRecordRouteBinding($key);

        return $record instanceof Model ? $record : null;
    }

    private function allowsManageMaterials(?Model $record, Route $route): bool
    {
        $module = $this->moduleForCourse($record, $route);

        return $module instanceof Module && (auth()->user()?->can('view', $module) ?? false);
    }

    private function allowsManageQuizzes(?Model $record, Route $route): bool
    {
        $module = $this->moduleForCourse($record, $route);

        return $module instanceof Module
            && (auth()->user()?->can('view', $module) ?? false)
            && (auth()->user()?->can('viewAny', Quiz::class) ?? false);
    }

    private function allowsManageQuizAttempts(?Model $record, Route $route): bool
    {
        $module = $this->moduleForCourse($record, $route);
        $quizId = $route->parameter('quiz');

        if (! $module instanceof Module || $quizId === null) {
            return false;
        }

        $quiz = $module->quizzes()->whereKey($quizId)->first();

        return $quiz instanceof Quiz && (auth()->user()?->can('viewAttempts', $quiz) ?? false);
    }

    private function moduleForCourse(?Model $record, Route $route): ?Module
    {
        if (! $record instanceof Course) {
            return null;
        }

        $moduleId = $route->parameter('module');

        if ($moduleId === null) {
            return null;
        }

        $module = $record->modules()->whereKey($moduleId)->first();

        return $module instanceof Module ? $module : null;
    }

    private function studentCanViewCourse(User $user, Tenant $tenant, Route $route): bool
    {
        $course = $this->courseForTenant($tenant, $route->parameter('course'));

        return $user->roleName() === RoleName::Siswa
            && $course instanceof Course
            && Gate::forUser($user)->allows('view', $course);
    }

    private function studentCanViewQuiz(User $user, Tenant $tenant, Route $route): bool
    {
        $course = $this->courseForTenant($tenant, $route->parameter('course'));
        $quizId = $route->parameter('quiz');

        if (! $course instanceof Course || $quizId === null) {
            return false;
        }

        $quiz = Quiz::query()
            ->whereKey($quizId)
            ->where('tenant_id', $tenant->id)
            ->first();

        return $user->roleName() === RoleName::Siswa
            && $quiz instanceof Quiz
            && $quiz->module()->where('tenant_id', $tenant->id)->where('course_id', $course->id)->exists()
            && Gate::forUser($user)->allows('view', $course)
            && Gate::forUser($user)->allows('view', $quiz);
    }

    private function canStreamMaterial(User $user, Tenant $tenant, Route $route): bool
    {
        $materialId = $route->parameter('material');

        if ($materialId === null) {
            return false;
        }

        $material = Material::query()
            ->whereKey($materialId)
            ->where('tenant_id', $tenant->id)
            ->first();

        return $material instanceof Material && Gate::forUser($user)->allows('stream', $material);
    }

    private function canPayInvoice(User $user, Tenant $tenant, Route $route): bool
    {
        $invoice = $this->invoiceForTenant($tenant, $route);

        return $invoice instanceof Invoice && Gate::forUser($user)->allows('pay', $invoice);
    }

    private function canViewInvoice(User $user, Tenant $tenant, Route $route): bool
    {
        $invoice = $this->invoiceForTenant($tenant, $route);

        return $invoice instanceof Invoice && Gate::forUser($user)->allows('view', $invoice);
    }

    private function courseForTenant(Tenant $tenant, mixed $slug): ?Course
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }

        $course = Course::query()
            ->where('tenant_id', $tenant->id)
            ->where('slug', $slug)
            ->first();

        return $course instanceof Course ? $course : null;
    }

    private function invoiceForTenant(Tenant $tenant, Route $route): ?Invoice
    {
        $invoiceId = $route->parameter('invoice');

        if ($invoiceId === null) {
            return null;
        }

        $invoice = Invoice::query()
            ->whereKey($invoiceId)
            ->where('tenant_id', $tenant->id)
            ->first();

        return $invoice instanceof Invoice ? $invoice : null;
    }

    private function routeTenantMatches(Route $route, Tenant $tenant): bool
    {
        $parameter = $route->parameter('tenant');

        if ($parameter === null) {
            return true;
        }

        if ($parameter instanceof Tenant) {
            return (int) $parameter->id === (int) $tenant->id;
        }

        return is_string($parameter) && $parameter === $tenant->slug;
    }

    private function matchGetRoute(string $url): ?Route
    {
        if (! $this->isSafeInternalUrl($url)) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        if (! is_string($path) || $path === '') {
            return null;
        }

        $target = $path.(is_string($query) && $query !== '' ? '?'.$query : '');

        try {
            return RouteFacade::getRoutes()->match(Request::create($target, 'GET'));
        } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
            return null;
        } catch (Throwable) {
            return null;
        }
    }

    private function isSafeInternalUrl(string $url): bool
    {
        $parts = parse_url($url);

        if ($parts === false) {
            return false;
        }

        if (isset($parts['host']) && strcasecmp((string) $parts['host'], request()->getHost()) !== 0) {
            return false;
        }

        $path = $parts['path'] ?? '';

        return is_string($path) && str_starts_with($path, '/');
    }

    private function isAuthRoute(string $name): bool
    {
        return str_contains($name, '.auth.')
            || str_contains($name, '.login')
            || str_contains($name, '.logout')
            || str_contains($name, '.password.');
    }

    /**
     * @param  callable(): bool  $callback
     */
    private function withPanel(?string $panelId, User $user, ?Tenant $tenant, callable $callback): bool
    {
        $previousPanel = Filament::getCurrentPanel();
        $previousTenant = Filament::getTenant();
        $previousContext = TenantContext::get();
        $previousTeam = getPermissionsTeamId();
        $previousUser = auth()->user();

        auth()->setUser($user);
        setPermissionsTeamId(PermissionTeam::idFor($user));
        $user->unsetRelation('roles');
        $user->unsetRelation('permissions');

        if ($panelId !== null) {
            Filament::setCurrentPanel(Filament::getPanel($panelId));
        }

        if ($tenant instanceof Tenant) {
            Filament::setTenant($tenant, isQuiet: true);
            TenantContext::set($tenant);
        }

        try {
            return $callback();
        } finally {
            if ($previousPanel !== null) {
                Filament::setCurrentPanel($previousPanel);
            }

            if ($previousTenant instanceof Model) {
                Filament::setTenant($previousTenant, isQuiet: true);
            }

            if ($previousContext instanceof Tenant) {
                TenantContext::set($previousContext);
            } else {
                TenantContext::forget();
            }

            setPermissionsTeamId($previousTeam);
            $user->unsetRelation('roles');
            $user->unsetRelation('permissions');

            if ($previousUser instanceof User) {
                auth()->setUser($previousUser);
            }
        }
    }
}
