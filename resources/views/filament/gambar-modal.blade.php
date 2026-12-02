{{-- Modal zoom gambar. Dipakai tabel & detail; script-nya dipasang sekali saja. --}}
<script>
    if (! window.buktiZoom) {
        window.buktiZoom = function (url) {
            var wrap = document.createElement('div');
            wrap.className = 'fixed inset-0 z-[9999] flex items-center justify-center bg-gray-950/70 p-4';
            wrap.setAttribute('role', 'dialog');
            wrap.setAttribute('aria-modal', 'true');
            wrap.setAttribute('aria-label', 'Bukti mutasi');
            wrap.innerHTML =
                '<div class="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">' +
                    '<div class="flex items-center justify-between gap-4 border-b border-gray-200 px-4 py-3">' +
                        '<span class="text-sm font-semibold text-gray-900">Bukti Mutasi</span>' +
                        '<button type="button" data-tutup class="rounded-md px-2 py-1 text-xl leading-none text-gray-500 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500" aria-label="Tutup">&times;</button>' +
                    '</div>' +
                    '<div class="overflow-auto bg-gray-50 p-4">' +
                        '<img src="' + url + '" alt="Bukti mutasi" class="mx-auto max-h-[75vh] w-auto rounded">' +
                    '</div>' +
                '</div>';

            var tutup = function () {
                wrap.remove();
                document.removeEventListener('keydown', onKey);
                document.body.style.overflow = '';
            };
            var onKey = function (e) { if (e.key === 'Escape') tutup(); };

            wrap.addEventListener('click', function (e) {
                if (e.target === wrap || e.target.closest('[data-tutup]')) tutup();
            });
            document.addEventListener('keydown', onKey);
            document.body.style.overflow = 'hidden';
            document.body.appendChild(wrap);
            wrap.querySelector('[data-tutup]').focus();
        };
    }
</script>
