<?php

namespace Tests\Unit;

use App\Support\KodePengambilanBuffer;
use PHPUnit\Framework\TestCase;

/** Format nomor dokumen buffer yang user tetapkan: M (masuk) & K (keluar). */
class KodePengambilanBufferTest extends TestCase
{
    public function test_contoh_format_nomor_dan_reset_counter_tahunan(): void
    {
        $this->assertSame('K02.01.26', KodePengambilanBuffer::format(2, 1, 2026));
        $this->assertSame('K11.01.26', KodePengambilanBuffer::format(11, 1, 2026));
        $this->assertSame('K134.04.26', KodePengambilanBuffer::format(134, 4, 2026));
        $this->assertSame('K2990.10.26', KodePengambilanBuffer::format(2990, 10, 2026));
        $this->assertSame('K01.01.27', KodePengambilanBuffer::format(1, 1, 2027));
    }

    public function test_seri_barang_masuk_memakai_awalan_m(): void
    {
        $this->assertSame('M02.01.26', KodePengambilanBuffer::format(2, 1, 2026, KodePengambilanBuffer::AWALAN_MASUK));
        $this->assertSame('M11.01.26', KodePengambilanBuffer::format(11, 1, 2026, KodePengambilanBuffer::AWALAN_MASUK));
        $this->assertSame('M134.04.26', KodePengambilanBuffer::format(134, 4, 2026, KodePengambilanBuffer::AWALAN_MASUK));
        $this->assertSame('M2990.10.26', KodePengambilanBuffer::format(2990, 10, 2026, KodePengambilanBuffer::AWALAN_MASUK));
        $this->assertSame('M01.01.27', KodePengambilanBuffer::format(1, 1, 2027, KodePengambilanBuffer::AWALAN_MASUK));
    }
}
