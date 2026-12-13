@props([
    'markers',
    'monitoringBaseUrl' => route('monitoring.index'),
])

@php
    $readyCount = $markers->where('readiness_status', 'ready')->count();
    $progressCount = $markers->where('readiness_status', 'in_progress')->count();
    $emptyCount = $markers->where('readiness_status', 'empty')->count();
@endphp

<div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="lg">Peta Sebaran Titik Lokasi Event</flux:heading>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                Gambaran sebaran kesiapan titik lokasi. Klik marker untuk melihat ringkasan dan membuka detail di Monitoring.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-3 text-xs">
            <span class="inline-flex items-center gap-1.5">
                <span class="size-2.5 rounded-full bg-emerald-600"></span>
                Siap / ACC ({{ $readyCount }})
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="size-2.5 rounded-full bg-blue-600"></span>
                Dalam Progres ({{ $progressCount }})
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="size-2.5 rounded-full bg-rose-600"></span>
                Belum Ada Data ({{ $emptyCount }})
            </span>
        </div>
    </div>

    <div
        wire:ignore
        x-data="{
            map: null,
            layerGroup: null,
            markers: @js($markers->all()),
            monitoringBaseUrl: @js($monitoringBaseUrl),
            initMap() {
                if (typeof window.L === 'undefined') {
                    setTimeout(() => this.initMap(), 50);
                    return;
                }
                if (this.map) {
                    return;
                }
                this.map = window.L.map(this.$refs.mapContainer, { scrollWheelZoom: false }).setView([0.5071, 101.4478], 11);
                window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '&copy; OpenStreetMap contributors',
                    maxZoom: 18,
                }).addTo(this.map);
                this.layerGroup = window.L.layerGroup().addTo(this.map);
                this.renderMarkers();
            },
            updateMarkers(nextMarkers) {
                this.markers = Array.isArray(nextMarkers) ? nextMarkers : [];
                if (this.map) {
                    this.renderMarkers();
                }
            },
            renderMarkers() {
                if (!this.map || !this.layerGroup) {
                    return;
                }
                this.layerGroup.clearLayers();
                if (!this.markers.length) {
                    return;
                }
                const colors = { ready: '#16a34a', in_progress: '#2563eb', empty: '#dc2626' };
                const bounds = [];
                this.markers.forEach((m) => {
                    const marker = window.L.circleMarker([m.latitude, m.longitude], {
                        radius: 10,
                        fillColor: colors[m.readiness_status] || '#2563eb',
                        color: '#ffffff',
                        weight: 2,
                        opacity: 1,
                        fillOpacity: 0.92,
                    });
                    const popupEl = document.createElement('div');
                    popupEl.className = 'space-y-1.5 text-xs';
                    popupEl.innerHTML = `
                        <div class='font-semibold'>${this.escape(m.location_code)} — ${this.escape(m.location_name)}</div>
                        <div class='text-zinc-600'>${this.escape(m.event_name)}</div>
                        <div>Status: <strong>${this.escape(m.readiness_label)}</strong></div>
                        <div>Absensi: ${m.attendances_total} &bull; Kegiatan: ${m.activities_total} (ACC: ${m.approved_activities})</div>
                    `;
                    const actionsEl = document.createElement('div');
                    actionsEl.className = 'flex items-center gap-2 pt-1';

                    const detailLink = document.createElement('a');
                    detailLink.href = `${this.monitoringBaseUrl}?event=${encodeURIComponent(m.event_id ?? '')}&location=${encodeURIComponent(m.id)}`;
                    detailLink.textContent = 'Detail & Unduhan';
                    detailLink.className = 'inline-block rounded bg-zinc-900 px-2.5 py-1 text-[11px] font-semibold text-white no-underline';
                    actionsEl.appendChild(detailLink);

                    popupEl.appendChild(actionsEl);
                    marker.bindPopup(popupEl);
                    marker.addTo(this.layerGroup);
                    bounds.push([m.latitude, m.longitude]);
                });
                if (bounds.length === 1) {
                    this.map.setView(bounds[0], 14);
                } else if (bounds.length > 1) {
                    this.map.fitBounds(bounds, { padding: [32, 32] });
                }
            },
            escape(val) {
                const div = document.createElement('div');
                div.textContent = val ?? '';
                return div.innerHTML;
            }
        }"
        x-init="initMap()"
        x-on:dashboard-map-updated.window="updateMarkers($event.detail?.markers ?? $event.detail?.[0]?.markers ?? [])"
        class="relative overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700"
    >
        <div x-ref="mapContainer" class="z-0 h-72 w-full bg-zinc-100 dark:bg-zinc-800"></div>
    </div>

    @if ($markers->isEmpty())
        <p class="text-xs text-zinc-500 dark:text-zinc-400">
            Belum ada titik lokasi pada filter saat ini yang memiliki koordinat GPS (latitude &amp; longitude).
        </p>
    @endif
</div>
