<?php

namespace Tests\Unit;

use App\Domain\Catalogue\SearchIndex;
use App\Support\Gstin;
use App\Support\Num;
use PHPUnit\Framework\TestCase;

class NumTest extends TestCase
{
    public function test_money_is_exact(): void
    {
        $this->assertSame(1999, Num::paise('19.99'));
        $this->assertSame(1000, Num::paise(10));
        $this->assertSame(1, Num::paise('0.005'));
        $this->assertSame('-0.05', Num::money(-5));
        $this->assertSame(30, Num::paise('0.1') + Num::paise('0.2'));
        $this->assertSame('1234.500', Num::qty(1234500));
        $this->assertSame('10', Num::plain('10.000'));
        $this->assertSame('100', Num::plain('100'));
    }

    public function test_gst_is_taken_out_of_the_inclusive_price(): void
    {
        $this->assertSame([100000, 18000], Num::splitTax(118000, '18.00'));
        foreach ([1, 99, 12345, 999999] as $p) {
            [$a, $b] = Num::splitTax($p, '18');
            $this->assertSame($p, $a + $b);
        }
        $this->assertSame([5000, 0], Num::splitTax(5000, '0'));
    }

    public function test_gstin_check_character(): void
    {
        $this->assertTrue(Gstin::valid('27AAPFU0939F1ZV')); // the specimen number used in public GST documentation
        $this->assertFalse(Gstin::valid('27AAPFU0939F1ZW'));
        $this->assertFalse(Gstin::valid('99AAPFU0939F1ZV'));
        $this->assertFalse(Gstin::valid(''));
    }

    public function test_sizes_are_written_many_ways(): void
    {
        foreach (['18 mm 8×4 ft', '18mm 8 x 4 feet', '18MM 8 by 4ft'] as $s) {
            $this->assertSame('18mm 8x4ft', SearchIndex::normalise($s), $s);
        }
    }
}
