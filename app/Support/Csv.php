<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descarga CSV que Excel abre bien en español: UTF-8 con BOM (tildes y ñ correctas)
 * y punto y coma como separador (Excel en configuración regional de Ecuador usa la coma como decimal).
 */
class Csv
{
    /**
     * @param  array<int, string>  $encabezados
     * @param  iterable<array<int, mixed>>  $filas
     */
    public static function descargar(string $archivo, array $encabezados, iterable $filas): StreamedResponse
    {
        return response()->streamDownload(function () use ($encabezados, $filas) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, $encabezados, ';', '"', '');
            foreach ($filas as $fila) {
                fputcsv($salida, array_map(self::celda(...), $fila), ';', '"', '');
            }
            fclose($salida);
        }, $archivo, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Números con coma decimal; textos tal cual (se neutralizan fórmulas como =, +, -, @). */
    private static function celda(mixed $valor): string
    {
        if (is_float($valor)) {
            return number_format($valor, 2, ',', '');
        }
        $texto = (string) $valor;

        return preg_match('/^[=+\-@]/', $texto) ? "'".$texto : $texto;
    }
}
