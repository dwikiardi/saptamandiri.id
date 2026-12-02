<?php

namespace App\Support;

/**
 * Nomor dokumen pengiriman / setoran — diturunkan dari id record.
 *
 * Contoh: BR-00001 (pengambilan buffer), PK-00001 (pengiriman), ST-00001 (setoran).
 */
final class KodeBuffer
{
    public static function format(int $id, string $prefix = 'BR'): string
    {
        return $prefix.'-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }
}
