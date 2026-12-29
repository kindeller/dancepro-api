<?php

namespace App\Shared\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

class MediaAccessCode
{
    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    public static function matches(Model $model, string $code, string $hashField, string $encryptedField): bool
    {
        $hash = $model->{$hashField};
        if (! $hash) {
            return false;
        }
        try {
            $saved = $model->{$encryptedField};
        } catch (DecryptException) {
            $saved = null;
        }
        if (is_string($saved) && Hash::check($saved, $hash)) {
            return hash_equals(self::normalize($saved), self::normalize($code));
        }
        // Compatibility for older hash-only codes saved entirely upper/lower case.
        foreach (array_unique([trim($code), self::normalize($code), mb_strtolower(trim($code))]) as $candidate) {
            if (Hash::check($candidate, $hash)) {
                return true;
            }
        }

        return false;
    }
}
