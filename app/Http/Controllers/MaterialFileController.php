<?php

namespace App\Http\Controllers;

use App\Materials\MaterialAccess;
use App\Materials\MaterialFile;
use App\Models\Material;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MaterialFileController extends Controller
{
    public function __invoke(Request $request, Tenant $tenant, int $material): StreamedResponse
    {
        $row = TenantQuery::findAny(Material::class, $material);
        $user = $request->user();

        if (! $row instanceof Material || (int) $row->tenant_id !== (int) $tenant->id) {
            abort(403);
        }

        if (! $user instanceof User || ! app(MaterialAccess::class)->canStream($user, $row)) {
            abort(403);
        }

        if (! MaterialFile::isOwned($tenant, $row->file_path)) {
            abort(404);
        }

        $path = (string) $row->file_path;

        abort_unless(Storage::disk(MaterialFile::disk())->exists($path), 404);

        return Storage::disk(MaterialFile::disk())->response(
            $path,
            MaterialFile::downloadName((string) ($row->original_name ?: 'materi.pdf')),
            ['Content-Type' => 'application/pdf'],
        );
    }
}
