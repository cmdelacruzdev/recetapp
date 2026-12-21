<?php

namespace Tests\Unit;

use App\Services\QuantityService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class QuantityServiceTest extends TestCase
{
    private QuantityService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new QuantityService();
    }

    public function test_normaliza_unidades_y_decimales_de_forma_estricta(): void
    {
        $cases = [
            '1 kg' => '1 kg',
            '500 g' => '500 g',
            '250g' => '250 g',
            '200mL' => '200 ml',
            '½  Kg.' => '0,5 kg',
            '1/2 unidad' => '0,5 ud',
            '1/4 unidad' => '0,25 ud',
            '1,5 kg' => '1,5 kg',
            '150 gramos' => '150 g',
            '100 gr' => '100 g',
            '2 ó 3' => '2,5 ud',
            '1 lata grande' => '1 ud',
            '1 tetra brick pequeño' => '1 ud',
            '600 g – 800 g' => '700 g',
            '1 cucharada' => '15 ml',
            '1 cucharadita' => '5 ml',
            '1 pizca' => 'al gusto',
            'al gusto' => 'al gusto',
            '' => 'al gusto',
        ];

        foreach ($cases as $input => $expected) {
            $result = $this->service->normalizeRecipeQuantity($input);
            $this->assertSame($expected, $result['quantity'], "Entrada: «{$input}»");
        }
    }

    public function test_rechaza_unidades_desconocidas_y_cantidades_no_numericas(): void
    {
        foreach (['1 vaso de agua', 'mucho', '1 taza', '-2 kg'] as $invalid) {
            try {
                $this->service->normalizeRecipeQuantity($invalid);
                $this->fail("Debió fallar: {$invalid}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_normaliza_entrada_estructurada(): void
    {
        $ok = $this->service->normalizeStructured('0,5', 'kg', false);
        $this->assertSame('0,5 kg', $ok['quantity']);
        $this->assertSame(0.5, $ok['quantity_value']);
        $this->assertSame('kg', $ok['quantity_unit']);
        $this->assertFalse($ok['quantity_to_taste']);

        $toTaste = $this->service->normalizeStructured(null, null, true);
        $this->assertSame('al gusto', $toTaste['quantity']);
        $this->assertNull($toTaste['quantity_value']);
        $this->assertNull($toTaste['quantity_unit']);
        $this->assertTrue($toTaste['quantity_to_taste']);

        $this->expectException(InvalidArgumentException::class);
        $this->service->normalizeStructured('1', 'lata', false);
    }

    public function test_suma_cantidades_compatibles_en_lista_de_compra(): void
    {
        $cases = [
            ['1 kg', '500 g', '1,5 kg'],
            ['250 g', '250 g', '500 g'],
            ['1 l', '200 ml', '1,2 l'],
            ['200 ml', '300 ml', '500 ml'],
            ['2 ud', '1 ud', '3 ud'],
            ['1 cucharada', '2 cucharadas', '45 ml'],
            ['1 ud', '200 g', '1 ud + 200 g'],
            ['100 ml', 'al gusto', '100 ml + al gusto'],
            ['al gusto', 'al gusto', 'al gusto'],
            ['2-3', '1 ud', '3,5 ud'],
        ];

        foreach ($cases as [$a, $b, $expected]) {
            $combined = $this->service->combine($this->service->parse($a), $this->service->parse($b));
            $this->assertSame($expected, $this->service->format($combined), "{$a} + {$b}");
        }
    }
}
