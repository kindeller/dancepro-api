<?php

namespace App\Features\Media\Support;

final class MediaStorageLayout
{
    /**
     * Roots are relative to the bucket, not to the application's default disk.
     * A trailing slash makes comparisons respect directory boundaries.
     */
    public function conflict(): ?string
    {
        $disks = [
            config('media.upload_disk'),
            config('media.legacy_disk'),
            config('media.competition_disk'),
            config('uploads.public_disk'),
        ];

        $operations = config('operations.filesystem_disk');
        $roots = [];
        foreach ($disks as $name) {
            $disk = config("filesystems.disks.$name");
            if (($disk['driver'] ?? null) !== 's3' || blank($disk['bucket'] ?? null)) {
                continue;
            }

            $bucket = $disk['bucket'];
            $root = (string) ($disk['root'] ?? '');
            if ($root !== '' && ! $this->validRoot($root)) {
                return "Invalid media storage prefix on [$name].";
            }

            $prefix = $root === '' ? '' : rtrim($root, '/').'/';
            if ($bucket === config('filesystems.disks.s3.bucket')) {
                $appRoot = trim((string) config('filesystems.disks.s3.root'), '/');
                if ($prefix === '' || ($appRoot !== '' && $this->overlaps($prefix, $appRoot.'/'))) {
                    return "Media storage [$name] overlaps application storage.";
                }
            }

            if ($bucket === config("filesystems.disks.$operations.bucket")) {
                $operationsRoot = trim((string) config("filesystems.disks.$operations.root"), '/');
                $intake = $operationsRoot === '' ? 'incoming/' : $operationsRoot.'/incoming/';
                if ($this->overlaps($prefix, $intake)) {
                    return "Media storage [$name] overlaps upload intake.";
                }
            }

            foreach ($roots[$bucket] ?? [] as $other => $existing) {
                if ($this->overlaps($prefix, $existing)) {
                    return "Media storage [$name] and [$other] require separate, non-overlapping prefixes.";
                }
            }
            $roots[$bucket][$name] = $prefix;
        }

        return null;
    }

    private function validRoot(string $root): bool
    {
        foreach (explode('/', rtrim($root, '/')) as $part) {
            if (in_array($part, ['', '.', '..'], true) || trim($part) !== $part
                || str_contains($part, '\\') || preg_match('/[[:cntrl:]]/', $part)) {
                return false;
            }
        }

        return true;
    }

    private function overlaps(string $left, string $right): bool
    {
        return str_starts_with($left, $right) || str_starts_with($right, $left);
    }
}
