<?php

namespace Tests\Unit;

use App\Support\AmountInWords;
use PHPUnit\Framework\TestCase;

class AmountInWordsTest extends TestCase
{
    public function test_spells_mexican_receipt_amounts(): void
    {
        $this->assertSame('DOCE MIL TRESCIENTOS CUARENTA Y CINCO PESOS 67/100 M.N.', AmountInWords::pesos(1_234_567));
        $this->assertSame('UN PESO 50/100 M.N.', AmountInWords::pesos(150));
        $this->assertSame('VEINTIÚN PESOS 00/100 M.N.', AmountInWords::pesos(2_100));
        $this->assertSame('CIENTO UN PESOS 00/100 M.N.', AmountInWords::pesos(10_100));
        $this->assertSame('UN MILLÓN DE PESOS 00/100 M.N.', AmountInWords::pesos(100_000_000));
        $this->assertSame('UN MILLÓN QUINIENTOS MIL PESOS 00/100 M.N.', AmountInWords::pesos(150_000_000));
        $this->assertSame('CERO PESOS 05/100 M.N.', AmountInWords::pesos(5));
    }
}
