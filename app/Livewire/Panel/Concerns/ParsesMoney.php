<?php

namespace App\Livewire\Panel\Concerns;

trait ParsesMoney
{
    /** "1.250,50" → 1250.5; boş → null; geçersiz → false */
    protected function parseMoney(mixed $value): float|false|null
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $clean = str_replace([' ', '₺'], '', $value);
        $clean = str_contains($clean, ',') ? str_replace(['.', ','], ['', '.'], $clean) : $clean;

        if (! is_numeric($clean) || (float) $clean < 0 || (float) $clean > 9999999) {
            return false;
        }

        return (float) $clean;
    }
}
