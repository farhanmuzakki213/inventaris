@props([
    'latField' => 'capturedLatitude',
    'lngField' => 'capturedLongitude',
    'accField' => 'locationAccuracyM',
    'capturedAtField' => 'capturedAt',
    'autoStart' => true,
    'title' => 'Koordinat GPS Lokasi',
])

@once
    <script>
        window.gpsCaptureBoxState = window.gpsCaptureBoxState || function (wire, config) {
            return {
                gpsStatus: 'idle',
                gpsError: '',
                gpsLatitude: '',
                gpsLongitude: '',
                gpsAccuracy: '',
                gpsCapturedAt: '',
                init() {
                    if (config.autoStart) {
                        this.captureGps();
                    }
                },
                clearGps() {
                    this.gpsLatitude = '';
                    this.gpsLongitude = '';
                    this.gpsAccuracy = '';
                    this.gpsCapturedAt = '';
                    wire[config.latField] = '';
                    wire[config.lngField] = '';
                    wire[config.accField] = '';
                    wire[config.capturedAtField] = '';
                },
                captureGps() {
                    if (!window.isSecureContext && !['localhost', '127.0.0.1'].includes(window.location.hostname)) {
                        this.gpsStatus = 'error';
                        this.gpsError = 'Akses GPS memerlukan HTTPS atau localhost.';
                        this.clearGps();
                        return;
                    }

                    if (!navigator.geolocation) {
                        this.gpsStatus = 'error';
                        this.gpsError = 'Peramban tidak mendukung HTML5 Geolocation.';
                        this.clearGps();
                        return;
                    }

                    this.gpsStatus = 'locating';
                    this.gpsError = '';

                    navigator.geolocation.getCurrentPosition(
                        (position) => {
                            const lat = position.coords.latitude.toFixed(8);
                            const lng = position.coords.longitude.toFixed(8);
                            const acc = position.coords.accuracy !== null && position.coords.accuracy !== undefined
                                ? Number(position.coords.accuracy).toFixed(2)
                                : '';
                            const capturedAt = new Date(position.timestamp || Date.now()).toISOString();

                            this.gpsLatitude = lat;
                            this.gpsLongitude = lng;
                            this.gpsAccuracy = acc;
                            this.gpsCapturedAt = capturedAt;
                            this.gpsStatus = 'locked';
                            this.gpsError = '';

                            wire[config.latField] = lat;
                            wire[config.lngField] = lng;
                            wire[config.accField] = acc;
                            wire[config.capturedAtField] = capturedAt;
                        },
                        (error) => {
                            this.gpsStatus = 'error';
                            this.clearGps();

                            switch (error.code) {
                                case 1:
                                    this.gpsError = 'Izin lokasi ditolak oleh browser. Aktifkan izin lokasi lalu coba ambil GPS lagi.';
                                    break;
                                case 2:
                                    this.gpsError = 'Sinyal lokasi/GPS tidak tersedia saat ini. Pastikan GPS aktif lalu coba lagi.';
                                    break;
                                case 3:
                                    this.gpsError = 'Waktu pengambilan GPS habis. Silakan pindah ke area terbuka lalu coba lagi.';
                                    break;
                                default:
                                    this.gpsError = 'Gagal mengambil koordinat GPS perangkat.';
                            }
                        },
                        {
                            enableHighAccuracy: true,
                            timeout: 15000,
                            maximumAge: 0,
                        }
                    );
                },
            };
        };
    </script>
@endonce

<div
    x-data="window.gpsCaptureBoxState($wire, {
        latField: '{{ $latField }}',
        lngField: '{{ $lngField }}',
        accField: '{{ $accField }}',
        capturedAtField: '{{ $capturedAtField }}',
        autoStart: @js((bool) $autoStart),
    })"
    x-on:gps-refresh-requested.window="captureGps()"
    class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/40"
>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <div class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $title }}</div>
            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                Wajib mengunci koordinat lokasi perangkat sebelum menyimpan.
            </div>
        </div>

        <flux:button type="button" size="sm" variant="filled" icon="map-pin" x-on:click="captureGps()">
            <span x-show="gpsStatus !== 'locating'">Ambil / Perbarui GPS</span>
            <span x-show="gpsStatus === 'locating'" x-cloak>Mengambil GPS...</span>
        </flux:button>
    </div>

    <div class="mt-3 text-xs">
        <template x-if="gpsStatus === 'locked'">
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200">
                <div><strong>GPS Terkunci:</strong> <span class="font-mono" x-text="gpsLatitude + ', ' + gpsLongitude"></span></div>
                <div class="mt-0.5 text-[11px]">
                    Akurasi: <span class="font-mono" x-text="(gpsAccuracy || '-') + ' m'"></span>
                    &bull; Waktu: <span class="font-mono" x-text="gpsCapturedAt"></span>
                </div>
            </div>
        </template>

        <template x-if="gpsStatus === 'locating'">
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-200">
                Sedang mengambil koordinat GPS dari peramban...
            </div>
        </template>

        <template x-if="gpsStatus === 'error'">
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-rose-800 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-200" x-text="gpsError"></div>
        </template>

        <template x-if="gpsStatus === 'idle'">
            <div class="rounded-lg border border-zinc-200 bg-white px-3 py-2 text-zinc-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300">
                Klik <strong>Ambil / Perbarui GPS</strong> untuk mengunci koordinat lokasi saat ini.
            </div>
        </template>
    </div>

    @error($latField)
        <p class="mt-2 text-xs text-rose-600">{{ $message }}</p>
    @enderror
    @error($lngField)
        <p class="mt-2 text-xs text-rose-600">{{ $message }}</p>
    @enderror
</div>
