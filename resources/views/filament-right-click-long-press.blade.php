{{-- Long-press di HP: ambil alih menu natif browser, kirim contextmenu ke BARIS. --}}
<style>
    /* Desktop: kolom aksi (tombol ⋮ BeforeColumns) disembunyikan — yang dipakai
       klik kanan. HP: kolom tampil, long-press juga membuka menu yang sama. */
    @media (min-width: 48rem) {
        /* Hanya tabel yang mengaktifkan plugin klik-kanan. Jangan sembunyikan
           tombol ⋮ di tabel lain (Barang/User/Gudang/Aset) yang mengandalkan
           tombol aksi, bukan klik-kanan. */
        .fi-right-click-table .fi-ta-actions-before-columns-position { display: none; }

        /* Layout tabel sungguhan — header DAN sel harus hilang bersama. */
        .fi-right-click-table table thead th.fi-ta-actions-header-cell,
        .fi-right-click-table table tbody td:has(> .fi-ta-actions) { display: none; }
    }

    /* iOS 17+ memunculkan menu "Salin tautan" native SEBELUM JS apa pun jalan.
       -webkit-touch-callout saja tidak cukup untuk <a>; user-select yang mengunci. */
    .fi-right-click-table .fi-ta-record,
    .fi-right-click-table .fi-ta-record *,
    .fi-right-click-table .fi-ta-row,
    .fi-right-click-table .fi-ta-row * {
        -webkit-touch-callout: none;
        user-select: none;
    }

    /* Tombol & input tetap bisa dipakai dan disalin. */
    .fi-right-click-table .fi-ta-row button,
    .fi-right-click-table .fi-ta-row input,
    .fi-right-click-table .fi-ta-row select,
    .fi-right-click-table .fi-ta-row textarea {
        -webkit-touch-callout: auto;
        user-select: auto;
    }
</style>

<script>
    (function () {
        if (window.__smiRightClickLongPress) return;
        window.__smiRightClickLongPress = true;

        var ROW = '.fi-ta-record, .fi-ta-row, tr.fi-ta-row';
        var TAHAN_MS = 600;
        var jariTerakhir = 0;

        function dariSentuhan() {
            return Date.now() - jariTerakhir < 1500;
        }

        document.addEventListener('pointerdown', function (e) {
            if (e.pointerType === 'touch') jariTerakhir = Date.now();
        }, true);

        function barisDari(el) {
            return el && el.closest ? el.closest(ROW) : null;
        }

        // Jalur 1: Android mengirim contextmenu saat ditahan.
        document.addEventListener('contextmenu', function (e) {
            if (!dariSentuhan()) return;          // desktop lewat apa adanya
            var baris = barisDari(e.target);
            if (!baris || baris.__smiKirimMenu) return;

            e.preventDefault();                    // matikan "Salin alamat link"
            e.stopImmediatePropagation();          // plugin jangan lihat event asli

            try {
                baris.__smiKirimMenu = true;
                // Dispatch ke BARIS: plugin menolak target a/button/input.
                baris.dispatchEvent(new MouseEvent('contextmenu', {
                    bubbles: true,
                    cancelable: true,
                    clientX: e.clientX,
                    clientY: e.clientY,
                }));
            } finally {
                delete baris.__smiKirimMenu;
            }
        }, true);

        // Jalur 2: iOS tidak mengirim contextmenu saat ditahan.
        document.addEventListener('pointerdown', function (e) {
            if (e.pointerType !== 'touch') return;
            var baris = barisDari(e.target);
            if (!baris) return;

            var x = e.clientX, y = e.clientY;
            var timer = setTimeout(function () {
                if (document.querySelector('.fi-right-click-menu.fi-open')) return;
                try {
                    baris.__smiKirimMenu = true;
                    baris.dispatchEvent(new MouseEvent('contextmenu', {
                        bubbles: true,
                        cancelable: true,
                        clientX: x,
                        clientY: y,
                    }));
                } finally {
                    delete baris.__smiKirimMenu;
                }
            }, TAHAN_MS);

            function batal() {
                clearTimeout(timer);
                document.removeEventListener('pointerup', batal, true);
                document.removeEventListener('pointercancel', batal, true);
                document.removeEventListener('pointermove', geser, true);
            }
            function geser(ev) {
                // Jari bergeser > 12px = scroll, bukan tahan.
                if (Math.abs(ev.clientX - x) > 12 || Math.abs(ev.clientY - y) > 12) batal();
            }
            document.addEventListener('pointerup', batal, true);
            document.addEventListener('pointercancel', batal, true);
            document.addEventListener('pointermove', geser, true);
        }, true);
    })();
</script>
