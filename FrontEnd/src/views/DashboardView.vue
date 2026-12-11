<template>
  <div class="dashboard-page">

    <!-- Start hero: the first thing a recycler sees is what to do next -->
    <div class="points-hero" v-reveal>
      <div class="points-bg"></div>
      <div class="ready-copy">
        <h1 class="ready-title">{{ $t('dashboard.readyTitle') }}</h1>
        <p class="ready-hint">{{ $t('dashboard.readyHint') }}</p>
      </div>
      <RouterLink to="/scan" class="start-btn">
        <PhCamera class="start-btn-icon" weight="bold" aria-hidden="true" />
        {{ $t('dashboard.startRecycling') }}
      </RouterLink>
    </div>

    <template v-if="platformMode">
      <div class="section-pad">
        <div v-if="demoDataLabel && auth.isDemo" class="demo-row"><DemoDataBadge /></div>
        <PointsCo2Card :simulated="auth.isDemo" :points="auth.displayBalance" :carbon="Number(auth.user?.total_carbon_saved || 0)" />
        <PointNotices kind="remove" />
        <CashOutHomeCard />
      </div>
    </template>
    <template v-else>
    <div class="section-pad">
      <div v-if="demoDataLabel && auth.isDemo" class="demo-row"><DemoDataBadge /></div>
      <div class="stats-row">
        <div class="stat-card">
          <span class="stat-label">{{ $t(auth.isDemo ? 'demoRole.points' : 'dashboard.totalPoints') }}</span>
          <strong class="stat-value">{{ auth.displayBalance }}</strong>
          <span class="stat-sub"><PhRecycle class="points-sub-icon" weight="regular" /> {{ $t('dashboard.keepRecycling') }}</span>
        </div>
        <div class="stat-card stat-carbon">
          <span class="stat-label"><PhGlobe class="points-sub-icon carbon-icon" weight="regular" aria-hidden="true" /> {{ $t('settings.carbonSaved') }}</span>
          <strong class="stat-value carbon-value">{{ (auth.user?.total_carbon_saved || 0).toFixed(2) }} <small class="stat-unit">kg</small></strong>
        </div>
      </div>
    </div>

    <div class="section-pad"><PointNotices kind="remove" /><CashOutHomeCard /></div>

    </template>
    <section class="section-pad">
      <h3 class="section-title"><PhMapPin class="points-sub-icon" weight="regular" /> {{ $t('dashboard.nearbyMachines') }}</h3>
      <p v-if="stations.length" class="section-subtitle">{{ $t('binAlerts.estimated') }}</p>
      <GpsPrompt :state="gpsState" @request="requestGps" />
      <div v-if="loadingMachines" class="map-placeholder" role="status">{{ $t('dashboard.locating') }}</div>
      <p v-else-if="locationError" role="status">{{ $t('platform.locationsError') }}</p>
      <p v-else-if="!stations.length">{{ $t('platform.locationsEmpty') }}</p>
      <div v-else class="platform-columns" :style="{ '--station-columns': stationColumns.length }">
        <div v-for="(column, c) in stationColumns" :key="c" class="platform-column">
          <StationCard v-for="station in column" :key="station.id" :station="station"
            :expanded-id="selectedMachineId" :now="nowTick" :distance-km="distanceKm(station)" @toggle="selectMachine">
            <div class="map-embed">
              <template v-if="hasStationPin(station)">
                <div ref="mapContainer" class="leaflet-map"></div>
                <span class="map-attribution">&copy; OpenStreetMap contributors</span>
              </template>
              <div v-else class="no-map">{{ $t('dashboard.locationNotSet') }}</div>
            </div>
            <a v-if="hasStationPin(station)" :href="getDirectionsUrl(station)" target="_blank" rel="noopener noreferrer" class="directions-btn">
              <PhMapTrifold class="points-sub-icon" weight="regular" aria-hidden="true" /> {{ $t('dashboard.getDirections') }}
            </a>
          </StationCard>
        </div>
      </div>
    </section>
    <div style="height:32px"></div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from 'vue'
import { useAuthStore } from '@/store/auth'
import PointNotices from '@/components/PointNotices.vue'
import api from '@/services/api'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import markerIconUrl from 'leaflet/dist/images/marker-icon.png'
import markerIcon2xUrl from 'leaflet/dist/images/marker-icon-2x.png'
import markerShadowUrl from 'leaflet/dist/images/marker-shadow.png'
import { RouterLink } from 'vue-router'
import { PhRecycle, PhGlobe, PhMapPin, PhMapTrifold, PhCamera } from '@phosphor-icons/vue'
import DemoDataBadge from '@/components/DemoDataBadge.vue'
import { demoDataLabel, platformMode } from '@/utils/featureFlags'
import StationCard from '@/components/platform/StationCard.vue'
import { splitColumns } from '@/utils/platform/splitColumns'
import CashOutHomeCard from '@/components/cashout/CashOutHomeCard.vue'
import PointsCo2Card from '@/components/platform/PointsCo2Card.vue'
import { normalizeDiscovery, hasStationPin } from '@/utils/discoveryStations'
import GpsPrompt from '@/components/GpsPrompt.vue'
import { useNearestStation } from '@/composables/useNearestStation'

// Leaflet's default marker icon paths are relative and break once bundled by Vite.
// Icon.Default._getIconUrl always prepends an auto-detected imagePath even when the
// url options below are overridden, doubling the path — deleting it falls back to
// the base Icon behavior, which uses these urls as-is.
delete L.Icon.Default.prototype._getIconUrl
L.Icon.Default.mergeOptions({
  iconRetinaUrl: markerIcon2xUrl,
  iconUrl: markerIconUrl,
  shadowUrl: markerShadowUrl,
})

const auth = useAuthStore()

// Keep heartbeat-derived status current while an existing Home tab stays open.
const nowTick = ref(new Date())
const nowTimer = setInterval(() => { nowTick.value = new Date() }, 30000)
onUnmounted(() => clearInterval(nowTimer))

const stations          = ref([])
const { state: gpsState, request: requestGps, distanceKm, sortStations } = useNearestStation()
// Two tight columns on wide screens (same breakpoint as the old grid), one on phones.
const wideQuery = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(min-width: 769px)') : null
const wide = ref(Boolean(wideQuery?.matches))
const onWideChange = (e) => { wide.value = e.matches }
const stationColumns = computed(() => splitColumns(sortStations(stations.value), wide.value ? 2 : 1))
const locationError     = ref(false)
const loadingMachines    = ref(true)
const selectedMachineId  = ref(null)

function selectMachine(machine) {
  selectedMachineId.value = selectedMachineId.value === machine.id ? null : machine.id
}

const mapContainer = ref(null)
let leafletMap = null
let mapGeneration = 0

function destroyMap() {
  mapGeneration++
  if (leafletMap) {
    leafletMap.remove()
    leafletMap = null
  }
}

// GPS sorting can move an expanded station to a different column and replace its map node.
watch([selectedMachineId, stationColumns], async ([id]) => {
  destroyMap()
  const generation = mapGeneration
  if (id == null) return

  const station = stations.value.find(s => s.machines.some(m => m.id === id))
  if (!hasStationPin(station)) return

  await nextTick()
  if (selectedMachineId.value !== id || generation !== mapGeneration) return
  // mapContainer is declared on an element inside v-for, so Vue always binds it
  // as an array of matching elements rather than a single node.
  const container = Array.isArray(mapContainer.value) ? mapContainer.value[0] : mapContainer.value
  if (!container) return

  leafletMap = L.map(container, {
    zoomControl: false,
    dragging: false,
    scrollWheelZoom: false,
    doubleClickZoom: false,
    attributionControl: false,
  }).setView([station.latitude, station.longitude], 16)

  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(leafletMap)
  L.marker([station.latitude, station.longitude]).addTo(leafletMap)

  // Re-measure once the expanded card has settled into the column layout.
  setTimeout(() => leafletMap?.invalidateSize(), 300)
})

onUnmounted(destroyMap)
onMounted(() => wideQuery?.addEventListener?.('change', onWideChange))
onUnmounted(() => wideQuery?.removeEventListener?.('change', onWideChange))

function getDirectionsUrl(station) {
  return `https://maps.google.com/?q=${station.latitude},${station.longitude}`
}

onMounted(async () => {
  try {
    const res = platformMode
      ? await api.get('/platform/locations', { params: { schema: 'stations_v2' } })
      : await api.get('/machines')
    stations.value = normalizeDiscovery(res.data).stations
  } catch {
    stations.value = []
    locationError.value = true
  }
  finally { loadingMachines.value = false }

  // Refresh user data (points hero reads auth.user directly)
  await auth.fetchMe()
})
</script>

<style scoped>
.platform-columns { display: grid; grid-template-columns: repeat(var(--station-columns, 1), minmax(0, 1fr)); align-items: start; gap: 12px; }
.platform-column { display: flex; flex-direction: column; gap: 12px; min-width: 0; }
.dashboard-page { background: var(--bg-primary); }

/* Points hero */
.points-hero {
  background: var(--grad-header);
  padding: 28px 20px 32px;
  text-align: center;
  position: relative;
  overflow: hidden;
}
.points-bg {
  position: absolute; inset: 0;
  background: radial-gradient(circle at 70% 50%, rgba(255,255,255,0.1) 0%, transparent 60%);
}
.ready-title { position: relative; color: white; font-size: 24px; font-weight: 800; line-height: 1.2; margin: 0 0 8px; }
.ready-hint { position: relative; color: rgba(255,255,255,0.9); font-size: 14px; line-height: 1.45; margin: 0 auto 18px; max-width: 420px; }
.start-btn {
  position: relative;
  display: inline-flex; align-items: center; justify-content: center; gap: 8px;
  min-height: 48px; padding: 0 28px; border-radius: 999px;
  background: white; color: var(--accent-blue);
  font-size: 16px; font-weight: 800; text-decoration: none;
  box-shadow: 0 6px 18px rgba(0,0,0,0.18);
  transition: transform 0.15s ease, box-shadow 0.15s ease;
}
.start-btn:hover { transform: translateY(-1px); box-shadow: 0 8px 22px rgba(0,0,0,0.22); }
.start-btn:focus-visible { outline: 3px solid rgba(255,255,255,0.8); outline-offset: 3px; }
.start-btn-icon { width: 20px; height: 20px; }

/* Points + CO2 (secondary) */
.demo-row { margin-bottom: 10px; }
.stats-row { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.stat-card { height: 100%; }
.stat-paired + .stat-paired { padding-inline-start: 6px; }
.stat-paired:has(+ .stat-paired) { padding-inline-end: 6px; }
.home-grid > .points-hero:not(:first-child) { margin-top: 20px; border-radius: var(--radius); }
.stat-card {
  display: flex; flex-direction: column; gap: 4px; min-width: 0;
  background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius);
  padding: 12px 14px;
}
.stat-label { display: flex; align-items: center; gap: 4px; line-height: 16px; color: var(--text-muted); font-size: 12px; font-weight: 600; }
.stat-value { color: var(--text-primary); font-size: 24px; font-weight: 800; line-height: 1.1; }
.carbon-icon, .carbon-value { color: var(--carbon-accent); }
.stat-unit { font-size: 0.6em; font-weight: 700; }
.stat-sub { color: var(--text-muted); font-size: 11px; }

.section-pad { padding: 20px 16px 0; }
.section-title { font-size: 15px; font-weight: 700; color: var(--text-primary); margin-bottom: 14px; }
.points-sub-icon { width: 14px; height: 14px; vertical-align: -2px; margin-right: 2px; }

/* Machines */
.map-placeholder { background: var(--bg-card); border-radius: var(--radius); padding: 40px; display: flex; align-items: center; justify-content: center; border: 1px solid var(--border); }
.leaflet-map { height: 160px; border-radius: 8px; }
.map-attribution { display: block; margin-top: 4px; font-size: 10px; color: var(--text-muted); text-align: right; }
.no-map { padding: 20px; text-align: center; color: var(--text-muted); font-size: 13px; background: var(--bg-hover); border-radius: 8px; }
.directions-btn {
  display: flex; align-items: center; justify-content: center; min-height: 44px; box-sizing: border-box; text-align: center; margin-top: 8px;
  padding: 10px; background: var(--accent-blue); color: white;
  border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 600;
}
.directions-btn:focus-visible { outline: 2px solid var(--accent-blue); outline-offset: 3px; }

/* ── Responsive ── */
@media (max-width: 480px) {
  .points-hero { padding: 22px 16px 24px; }
  .ready-title { font-size: 21px; }
  .ready-hint { font-size: 13px; }
  .stat-value { font-size: 20px; }

  .section-pad { padding: 14px 12px 0; }
  .section-title { font-size: 14px; }

}

@media (max-width: 360px) {
  .stats-row { gap: 8px; }
  .stat-card { padding: 10px; }
}
@media (min-width: 769px) {
  .points-hero {
    max-width: var(--recycler-desktop-card-width);
    margin-inline: auto;
    width: calc(100% - 2 * var(--recycler-desktop-gutter));
    border-radius: 0 0 var(--radius) var(--radius);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    text-align: start;
    padding: 28px 24px;
  }
  .ready-title { font-size: 30px; }
  .ready-hint { margin: 0; }
  .start-btn { flex-shrink: 0; }
  .section-pad {
    max-width: var(--recycler-desktop-content-width);
    margin-inline: auto;
    padding-inline: var(--recycler-desktop-gutter);
  }
}
</style>
