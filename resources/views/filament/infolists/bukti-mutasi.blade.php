{{-- Bukti mutasi di halaman detail; klik = modal gambar. --}}
@php
    $path = $getRecord()->bukti_transfer;
    $url = filled($path) ? \Illuminate\Support\Facades\Storage::disk('public')->url($path) : null;
@endphp

@if ($url)
    <button type="button" onclick="buktiZoom('{{ $url }}')" title="Klik untuk melihat bukti mutasi"
            class="cursor-zoom-in rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
        <img src="{{ $url }}" alt="Bukti mutasi" class="max-h-72 rounded ring-1 ring-gray-200">
    </button>
@else
    <span class="text-sm text-gray-400">Belum ada bukti mutasi.</span>
@endif

@include('filament.gambar-modal')
