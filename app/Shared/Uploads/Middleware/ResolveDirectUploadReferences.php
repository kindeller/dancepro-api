<?php

namespace App\Shared\Uploads\Middleware;

use App\Features\Operations\Services\GuardDuty\ScanPlan;
use App\Shared\Uploads\Models\DirectUpload;
use App\Shared\Uploads\Services\S3UploadedFile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ResolveDirectUploadReferences
{
    public function handle(Request $request, Closure $next): Response
    {
        // input() does not prime Laravel's converted-file cache before replacing the file bag.
        if ($request->input('_direct_uploads') !== null) {
            abort_unless(is_string($request->input('_direct_uploads')), 422, 'Invalid upload references.');
            $references = json_decode((string) $request->input('_direct_uploads'), true);
            abort_unless($request->user() && is_array($references) && count($references) <= 20, 422, 'Invalid upload references.');
            $files = $request->files->all();
            foreach ($references as $field => $uuid) {
                abort_unless(is_string($uuid) && Str::isUuid($uuid), 422);
                $upload = DirectUpload::where('uuid', $uuid)->where('user_id', $request->user()->id)->whereIn('purpose', ['internal', 'customer'])->where('status', 'complete')->where('expires_at', '>', now())->firstOrFail();
                abort_if(str_starts_with($upload->storage_key, 'incoming/') || (ScanPlan::required() && ! $upload->guardduty_version), 409, 'This upload requires security scanning.');
                $allowed = $upload->purpose === 'customer' ? $request->user()->canAccessCustomer() : ($request->user()->canAccessAdmin() || $request->user()->canAccessCrew());
                abort_unless($allowed && $upload->target_path === $request->getPathInfo()
                    && $upload->target_method === $request->method() && $upload->field === $field, 403, 'This upload belongs to a different form.');
                abort_if(Arr::has($files, $field), 422, 'Supply a file or its S3 reference, not both.');
                Arr::set($files, $field, new S3UploadedFile($upload));
            }
            $request->files->replace($files);
            $request->request->remove('_direct_uploads');
        }

        return $next($request);
    }
}
