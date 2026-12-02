<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['badan_usaha', 'nama', 'npwp', 'sumber_no', 'aktif'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * Nama tampil gabungan badan usaha + nama.
     */
    public function label(): string
    {
        return trim(($this->badan_usaha ? $this->badan_usaha.' ' : '').$this->nama);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
        ];
    }
}
