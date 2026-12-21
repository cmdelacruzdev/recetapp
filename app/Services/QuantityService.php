<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Catálogo y operaciones de cantidades.
 *
 * Unidades medidas permitidas:
 *  - masa: mg, g, kg
 *  - volumen: ml, cl, dl, l
 *  - conteo: ud
 *
 * «Al gusto» es un estado cualitativo independiente (sin valor ni unidad).
 */
class QuantityService
{
    public const UNITS = ['mg', 'g', 'kg', 'ml', 'cl', 'dl', 'l', 'ud'];

    private const MASS = [
        'mg' => ['base' => 'g', 'factor' => 0.001],
        'g' => ['base' => 'g', 'factor' => 1.0],
        'kg' => ['base' => 'g', 'factor' => 1000.0],
    ];

    private const VOLUME = [
        'ml' => ['base' => 'ml', 'factor' => 1.0],
        'cl' => ['base' => 'ml', 'factor' => 10.0],
        'dl' => ['base' => 'ml', 'factor' => 100.0],
        'l' => ['base' => 'ml', 'factor' => 1000.0],
    ];

    /**
     * alias => [unidad canónica, multiplicador]
     */
    private const ALIASES = [
        'kilogramos' => ['kg', 1.0],
        'kilogramo' => ['kg', 1.0],
        'kilos' => ['kg', 1.0],
        'kilo' => ['kg', 1.0],
        'kg.' => ['kg', 1.0],
        'kg' => ['kg', 1.0],
        'miligramos' => ['mg', 1.0],
        'miligramo' => ['mg', 1.0],
        'mg' => ['mg', 1.0],
        'gramos' => ['g', 1.0],
        'gramo' => ['g', 1.0],
        'gr.' => ['g', 1.0],
        'gr' => ['g', 1.0],
        'g' => ['g', 1.0],
        'mililitros' => ['ml', 1.0],
        'mililitro' => ['ml', 1.0],
        'ml' => ['ml', 1.0],
        'centilitros' => ['cl', 1.0],
        'centilitro' => ['cl', 1.0],
        'cl' => ['cl', 1.0],
        'decilitros' => ['dl', 1.0],
        'decilitro' => ['dl', 1.0],
        'dl' => ['dl', 1.0],
        'litros' => ['l', 1.0],
        'litro' => ['l', 1.0],
        'l.' => ['l', 1.0],
        'l' => ['l', 1.0],
        'cucharadas' => ['ml', 15.0],
        'cucharada' => ['ml', 15.0],
        'cucharaditas' => ['ml', 5.0],
        'cucharadita' => ['ml', 5.0],
        'cucharas pequenas' => ['ml', 5.0],
        'cuchara pequena' => ['ml', 5.0],
        'cucharitas' => ['ml', 5.0],
        'cucharita' => ['ml', 5.0],
        'unidades' => ['ud', 1.0],
        'unidad' => ['ud', 1.0],
        'uds' => ['ud', 1.0],
        'ud' => ['ud', 1.0],
        'u' => ['ud', 1.0],
        'dientes' => ['ud', 1.0],
        'diente' => ['ud', 1.0],
        'hojas' => ['ud', 1.0],
        'hoja' => ['ud', 1.0],
        'ramas' => ['ud', 1.0],
        'rama' => ['ud', 1.0],
        'latas' => ['ud', 1.0],
        'lata' => ['ud', 1.0],
        'botes' => ['ud', 1.0],
        'bote' => ['ud', 1.0],
        'paquetes' => ['ud', 1.0],
        'paquete' => ['ud', 1.0],
        'sobres' => ['ud', 1.0],
        'sobre' => ['ud', 1.0],
        'pastillas' => ['ud', 1.0],
        'pastilla' => ['ud', 1.0],
        'filetes' => ['ud', 1.0],
        'filete' => ['ud', 1.0],
        'lonchas' => ['ud', 1.0],
        'loncha' => ['ud', 1.0],
        'rodajas' => ['ud', 1.0],
        'rodaja' => ['ud', 1.0],
        'trozos' => ['ud', 1.0],
        'trozo' => ['ud', 1.0],
        'manojos' => ['ud', 1.0],
        'manojo' => ['ud', 1.0],
        'cabezas' => ['ud', 1.0],
        'cabeza' => ['ud', 1.0],
        'vasos' => ['ud', 1.0],
        'vaso' => ['ud', 1.0],
        'vasitos' => ['ud', 1.0],
        'vasito' => ['ud', 1.0],
        'botellines' => ['ud', 1.0],
        'botellín' => ['ud', 1.0],
        'botellin' => ['ud', 1.0],
        'tetra bricks' => ['ud', 1.0],
        'tetra brick' => ['ud', 1.0],
        'tetrabricks' => ['ud', 1.0],
        'tetrabrick' => ['ud', 1.0],
        'rebanadas' => ['ud', 1.0],
        'rebanada' => ['ud', 1.0],
        'lomos' => ['ud', 1.0],
        'lomo' => ['ud', 1.0],
        'chuletas' => ['ud', 1.0],
        'chuleta' => ['ud', 1.0],
        'pechugas' => ['ud', 1.0],
        'pechuga' => ['ud', 1.0],
        'racimos' => ['ud', 1.0],
        'racimo' => ['ud', 1.0],
        'láminas' => ['ud', 1.0],
        'laminas' => ['ud', 1.0],
        'lámina' => ['ud', 1.0],
        'lamina' => ['ud', 1.0],
        'puñados' => ['ud', 1.0],
        'puñado' => ['ud', 1.0],
        'punnados' => ['ud', 1.0],
        'punnado' => ['ud', 1.0],
    ];

    private const APPROX_PATTERN = '/\b(al\s+gusto|pizca|pizcas|chorre[oó]n|chorrito|un\s+poco|aprox\.?|aproximad[oa]s?|seg[uú]n|cantidad|presupuesto)\b/iu';

    /**
     * Parsea una cantidad. Acepta el formato canónico y entradas heredadas
     * (fracciones, rangos, alias de unidades, «al gusto», etc.).
     *
     * @return array{terms: array<int, array{value: float, unit: string}>, to_taste: bool}
     */
    public function parse(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return ['terms' => [], 'to_taste' => false];
        }

        // Sumas compuestas guardadas p. ej. en la lista de la compra.
        if (preg_match('/\s+\+\s+/u', $raw)) {
            $parts = preg_split('/\s+\+\s+/u', $raw) ?: [];
            $result = ['terms' => [], 'to_taste' => false];
            foreach ($parts as $part) {
                $parsed = $this->parseSingle($part);
                $result = $this->combine($result, $parsed);
            }

            return $result;
        }

        return $this->parseSingle($raw);
    }

    /**
     * @return array{terms: array<int, array{value: float, unit: string}>, to_taste: bool}
     */
    private function parseSingle(string $raw): array
    {
        $s = $this->clean($raw);

        if (preg_match(self::APPROX_PATTERN, $s)) {
            return ['terms' => [], 'to_taste' => true];
        }

        $num = '(?:[½¼¾⅓⅔]|\d+\s+\d+\s*/\s*\d+|\d+\s*\/\s*\d+|\d+(?:[.,]\d+)?)';

        // Rango con unidad en ambos extremos: "600 g – 800 g"
        if (preg_match('~^(' . $num . ')\s+([^\d+]+?)\s*(?:–|—|-|ó|o|a)\s*(' . $num . ')\s+([^\d+]+?)$~u', $s, $m)) {
            $unit1 = $this->parseUnitPhrase($m[2]);
            $unit2 = $this->parseUnitPhrase($m[4]);
            $v1 = $this->number($m[1]) * $unit1['multiplier'];
            $v2 = $this->number($m[3]) * $unit2['multiplier'];

            return $this->rangeToQuantity($v1, $unit1['unit'], $v2, $unit2['unit']);
        }

        // Rango sin unidad en los extremos: "2 ó 3 filetes"
        if (preg_match('~^(' . $num . ')\s*(?:–|—|-|ó|o|a)\s*(' . $num . ')\s*(.*)$~u', $s, $m)) {
            $mid = ($this->number($m[1]) + $this->number($m[2])) / 2;
            $rest = trim($m[3]);
            $unit = $rest === '' ? ['unit' => 'ud', 'multiplier' => 1.0] : $this->parseUnitPhrase($rest);

            return ['terms' => [[
                'value' => $this->round($mid * $unit['multiplier']),
                'unit' => $unit['unit'],
            ]], 'to_taste' => false];
        }

        if (!preg_match('~^(' . $num . ')\s*(.*)$~u', $s, $m)) {
            throw new InvalidArgumentException("Cantidad no válida: «{$raw}».");
        }

        $value = $this->number($m[1]);
        $rest = trim($m[2]);
        if ($rest === '') {
            $unit = ['unit' => 'ud', 'multiplier' => 1.0];
        } else {
            $unit = $this->parseUnitPhrase($rest);
        }

        $value = $this->round($value * $unit['multiplier']);
        if ($value <= 0) {
            throw new InvalidArgumentException("La cantidad debe ser mayor que cero: «{$raw}».");
        }

        return ['terms' => [['value' => $value, 'unit' => $unit['unit']]], 'to_taste' => false];
    }

    /**
     * @return array{unit: string, multiplier: float}
     */
    private function parseUnitPhrase(string $phrase): array
    {
        $s = $this->clean($phrase);
        if ($s === '') {
            throw new InvalidArgumentException('Unidad de medida vacía.');
        }

        $aliases = array_keys(self::ALIASES);
        usort($aliases, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($aliases as $alias) {
            if (str_starts_with($s, $alias)) {
                $remaining = trim(substr($s, strlen($alias)));
                // Descriptores de tamaño que pueden seguir a la unidad.
                $remaining = preg_replace(
                    '/^(?:(?:grande|grandes|median[oa]s?|pequen[oa]s?|llena?s?|rasa?s?|de\s+las\s+grandes)\b\s*)+/u',
                    '',
                    $remaining
                ) ?? $remaining;
                $remaining = trim($remaining);
                if ($remaining === '') {
                    [$unit, $multiplier] = self::ALIASES[$alias];
                    return ['unit' => $unit, 'multiplier' => $multiplier];
                }
            }
        }

        throw new InvalidArgumentException("Unidad no reconocida: «{$phrase}». Usa mg, g, kg, ml, cl, dl, l o ud.");
    }

    private function parseUnitExact(string $unit): string
    {
        $u = $this->clean($unit);
        if (in_array($u, self::UNITS, true)) {
            return $u;
        }

        throw new InvalidArgumentException("Unidad no válida: «{$unit}». Usa mg, g, kg, ml, cl, dl, l o ud.");
    }

    private function rangeToQuantity(float $v1, string $u1, float $v2, string $u2): array
    {
        if ($u1 === $u2) {
            $value = $this->round(($v1 + $v2) / 2);

            return ['terms' => [['value' => $value, 'unit' => $u1]], 'to_taste' => false];
        }
        $dim1 = $this->dimension($u1);
        $dim2 = $this->dimension($u2);
        if ($dim1 !== null && $dim1 === $dim2) {
            $base1 = $v1 * ($dim1 === 'mass' ? self::MASS[$u1]['factor'] : self::VOLUME[$u1]['factor']);
            $base2 = $v2 * ($dim2 === 'mass' ? self::MASS[$u2]['factor'] : self::VOLUME[$u2]['factor']);
            $midBase = ($base1 + $base2) / 2;
            $target = $this->chooseDisplayUnit($dim1, $u1, $u2, $base1 + $base2);
            $factor = $dim1 === 'mass' ? self::MASS[$target]['factor'] : self::VOLUME[$target]['factor'];

            return ['terms' => [['value' => $this->round($midBase / $factor), 'unit' => $target]], 'to_taste' => false];
        }

        throw new InvalidArgumentException("No se puede mezclar unidades incompatibles en un rango ({$u1}, {$u2}).");
    }

    private function dimension(string $unit): ?string
    {
        if (isset(self::MASS[$unit])) {
            return 'mass';
        }
        if (isset(self::VOLUME[$unit])) {
            return 'volume';
        }
        if ($unit === 'ud') {
            return 'count';
        }

        return null;
    }

    private function clean(string $raw): string
    {
        $s = mb_strtolower(trim($raw));
        $s = str_replace(["\u{00A0}", "\u{200B}", "\xC2\xA0"], ' ', $s);
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        // Alias sin acentos para «pequeña»/«pequeño» y variantes de cuchara.
        $s = str_replace(['pequeña', 'pequeñas', 'pequeño', 'pequeños'], ['pequena', 'pequenas', 'pequeno', 'pequenos'], $s);

        return trim($s);
    }

    private function number(string $raw): float
    {
        $original = trim(preg_replace('/[\x{00A0}\x{200B}]/u', ' ', $raw) ?? $raw);
        // Fracción mixta explícita: «1 1/2».
        if (preg_match('/^(\d+)\s+(\d+)\s*\/\s*(\d+)$/u', $original, $m) && (float) $m[3] != 0.0) {
            return (float) $m[1] + ((float) $m[2] / (float) $m[3]);
        }
        $s = str_replace(' ', '', $original);
        $s = str_replace('½', '1/2', $s);
        $s = str_replace('¼', '1/4', $s);
        $s = str_replace('¾', '3/4', $s);
        $s = str_replace(['⅓', '⅔'], ['1/3', '2/3'], $s);

        if (str_contains($s, '/')) {
            $parts = explode('/', $s, 2);
            if (count($parts) === 2 && is_numeric($parts[0]) && is_numeric($parts[1]) && (float) $parts[1] != 0.0) {
                return (float) $parts[0] / (float) $parts[1];
            }
        }

        $s = str_replace(',', '.', $s);
        if (!is_numeric($s)) {
            throw new InvalidArgumentException("Número no válido: «{$raw}».");
        }

        return (float) $s;
    }

    public function normalizeRecipeQuantity(string $raw): array
    {
        if (trim($raw) === '') {
            return $this->structuredResult(['terms' => [], 'to_taste' => true]);
        }

        $parsed = $this->parse($raw);
        if (count($parsed['terms']) > 1) {
            throw new InvalidArgumentException("La cantidad de una receta debe ser un único valor numérico con unidad: «{$raw}».");
        }
        if (count($parsed['terms']) === 0 && !$parsed['to_taste']) {
            $parsed['to_taste'] = true;
        }

        return $this->structuredResult($parsed);
    }

    public function normalizeStructured(mixed $value, ?string $unit, bool $toTaste): array
    {
        if ($toTaste) {
            return $this->structuredResult(['terms' => [], 'to_taste' => true]);
        }

        if ($value === null || $value === '') {
            throw new InvalidArgumentException('Indica una cantidad numérica o marca «Al gusto».');
        }

        if (!is_numeric(str_replace(',', '.', (string) $value))) {
            throw new InvalidArgumentException('La cantidad debe ser numérica y usar punto o coma decimal.');
        }

        $number = (float) str_replace(',', '.', (string) $value);
        if ($number <= 0) {
            throw new InvalidArgumentException('La cantidad debe ser mayor que cero.');
        }

        $u = $this->parseUnitExact((string) $unit);
        $number = $this->round($number);

        return $this->structuredResult(['terms' => [['value' => $number, 'unit' => $u]], 'to_taste' => false]);
    }

    /**
     * @param array{terms: array<int, array{value: float, unit: string}>, to_taste: bool} $parsed
     */
    private function structuredResult(array $parsed): array
    {
        $term = $parsed['terms'][0] ?? null;

        return [
            'quantity' => $this->format($parsed),
            'quantity_value' => $term ? $this->round($term['value']) : null,
            'quantity_unit' => $term['unit'] ?? null,
            'quantity_to_taste' => (bool) $parsed['to_taste'],
            'parsed' => $parsed,
        ];
    }

    public function formatStored(mixed $value, mixed $unit, mixed $toTaste, mixed $legacy = ''): string
    {
        if (filter_var($toTaste, FILTER_VALIDATE_BOOLEAN)) {
            return 'al gusto';
        }

        if ($value !== null && $value !== '' && $unit !== null && $unit !== '') {
            $u = $this->parseUnitExact((string) $unit);
            $n = $this->round((float) $value);
            if ($n > 0) {
                return $this->format(['terms' => [['value' => $n, 'unit' => $u]], 'to_taste' => false]);
            }
        }

        $legacy = trim((string) $legacy);
        if ($legacy === '') {
            return '';
        }

        try {
            return $this->format($this->parse($legacy));
        } catch (\Throwable) {
            return $legacy;
        }
    }

    /**
     * @param array{terms: array<int, array{value: float, unit: string}>, to_taste: bool} $q
     */
    public function format(array $q): string
    {
        $terms = $q['terms'] ?? [];
        $parts = [];
        foreach ($terms as $term) {
            $value = $this->round((float) $term['value']);
            if ($value <= 0) {
                continue;
            }
            $parts[] = $this->formatNumber($value) . ' ' . $term['unit'];
        }
        if (!empty($q['to_taste'])) {
            $parts[] = 'al gusto';
        }

        return implode(' + ', $parts);
    }

    public function formatOne(float $value, string $unit): string
    {
        return $this->format(['terms' => [['value' => $this->round($value), 'unit' => $unit]], 'to_taste' => false]);
    }

    private function formatNumber(float $value): string
    {
        $s = number_format($value, 3, '.', '');
        $s = rtrim(rtrim($s, '0'), '.');

        return str_replace('.', ',', $s);
    }

    /**
     * Combina dos cantidades sumando solo magnitudes compatibles.
     *
     * @param array{terms: array<int, array{value: float, unit: string}>, to_taste: bool} $a
     * @param array{terms: array<int, array{value: float, unit: string}>, to_taste: bool} $b
     * @return array{terms: array<int, array{value: float, unit: string}>, to_taste: bool}
     */
    public function combine(array $a, array $b): array
    {
        $result = [
            'terms' => array_map(fn($t) => ['value' => (float) $t['value'], 'unit' => $t['unit']], $a['terms'] ?? []),
            'to_taste' => !empty($a['to_taste']),
        ];

        foreach (($b['terms'] ?? []) as $newTerm) {
            $rounded = $this->round((float) $newTerm['value']);
            $newUnit = $newTerm['unit'];
            if ($rounded <= 0) {
                continue;
            }

            $merged = false;
            foreach ($result['terms'] as $index => $existing) {
                $existingDim = $this->dimension($existing['unit']);
                $newDim = $this->dimension($newUnit);

                if ($existingDim === $newDim && $newDim !== null) {
                    if ($newDim === 'mass' || $newDim === 'volume') {
                        $f1 = $newDim === 'mass' ? self::MASS[$existing['unit']]['factor'] : self::VOLUME[$existing['unit']]['factor'];
                        $f2 = $newDim === 'mass' ? self::MASS[$newUnit]['factor'] : self::VOLUME[$newUnit]['factor'];
                        $sumBase = $existing['value'] * $f1 + $rounded * $f2;
                        if ($existing['unit'] === $newUnit) {
                            $target = $existing['unit'];
                        } else {
                            $target = $this->chooseDisplayUnit($newDim, $existing['unit'], $newUnit, $sumBase);
                        }
                        $targetFactor = $newDim === 'mass' ? self::MASS[$target]['factor'] : self::VOLUME[$target]['factor'];
                        $result['terms'][$index] = [
                            'value' => $this->round($sumBase / $targetFactor),
                            'unit' => $target,
                        ];
                    } else {
                        $result['terms'][$index] = [
                            'value' => $this->round($existing['value'] + $rounded),
                            'unit' => 'ud',
                        ];
                    }
                    $merged = true;
                    break;
                }
            }

            if (!$merged) {
                $result['terms'][] = ['value' => $rounded, 'unit' => $newUnit];
            }
        }

        if (!empty($b['to_taste'])) {
            $result['to_taste'] = true;
        }

        return $result;
    }

    private function chooseDisplayUnit(string $dimension, string $unitA, string $unitB, float $totalBase): string
    {
        if ($unitA === $unitB) {
            return $unitA;
        }
        if ($dimension === 'mass') {
            if ($unitA === 'kg' || $unitB === 'kg' || $totalBase >= 1000.0) {
                return 'kg';
            }
            if (($unitA === 'mg' || $unitB === 'mg') && $totalBase < 1.0) {
                return 'mg';
            }
            return 'g';
        }
        if ($dimension === 'volume') {
            if ($unitA === 'l' || $unitB === 'l' || $totalBase >= 1000.0) {
                return 'l';
            }
            if (($unitA === 'dl' || $unitB === 'dl') && $totalBase < 100.0) {
                return 'dl';
            }
            if (($unitA === 'cl' || $unitB === 'cl') && $totalBase < 10.0) {
                return 'cl';
            }
            return 'ml';
        }

        return 'ud';
    }

    private function round(float $value): float
    {
        return round($value, 3);
    }
}
