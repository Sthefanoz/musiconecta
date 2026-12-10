<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida la cédula en el back-end (no basta con validarla en JavaScript):
 * debe tener exactamente 10 dígitos numéricos.
 */
class CedulaEcuatoriana implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::esValida((string) $value)) {
            $fail('La :attribute debe tener exactamente 10 dígitos numéricos.');
        }
    }

    public static function esValida(string $cedula): bool
    {
        return (bool) preg_match('/^\d{10}$/', $cedula);
    }

    /** Ayuda para el seeder: genera el décimo dígito (módulo 10) de cédulas de demostración realistas. */
    public static function digitoVerificador(string $nueve): int
    {
        $suma = 0;
        for ($i = 0; $i < 9; $i++) {
            $producto = (int) $nueve[$i] * ($i % 2 === 0 ? 2 : 1);
            $suma += $producto > 9 ? $producto - 9 : $producto;
        }

        return (10 - $suma % 10) % 10;
    }
}
