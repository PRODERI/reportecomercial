<?php

namespace App\Contracts;

interface DataSourceInterface
{
    /**
     * Extrae y normaliza los datos de la fuente para el rango dado.
     * Debe devolver el esquema común (sección 1.4 del CLAUDE.md) y nunca
     * dejar escapar una excepción: cualquier fallo se captura internamente
     * y se refleja en el campo "status"/"error_message" del array devuelto.
     *
     * @return array{source: string, extracted_at: string, period: array{start: string, end: string}, status: string, error_message: string|null, data: array<string, mixed>}
     */
    public function extract(string $startDate, string $endDate): array;

    /**
     * Verifica que las credenciales/configuración necesarias estén presentes
     * y sean válidas antes de intentar extraer datos.
     */
    public function validateConfig(): bool;

    /**
     * Identificador único de la fuente, debe coincidir con la clave usada
     * en config/sources.php y con el campo "source" de DataSnapshot.
     */
    public function sourceName(): string;
}
