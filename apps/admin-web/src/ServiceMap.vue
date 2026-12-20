<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { LocateFixed, Minus, Plus } from '@lucide/vue'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { t } from './i18n'
import { boundary, centre, colourFor, latLng, localTiles, routePosition, type MapRoute } from './mock-map'
import type { Point, RecordRow } from './operations'

const props = defineProps<{
  zones: RecordRow[]
  selected?: number
  draft?: Point[]
  pin?: Point
  routes?: MapRoute[]
  currentRoute?: number
  picking?: boolean
}>()
const emit = defineEmits<{
  pick: [point: Point]
  select: [id: number]
  route: [id: number]
  move: [index: number, point: Point]
}>()
const host = ref<HTMLDivElement>()
let map: L.Map | undefined
let resize: ResizeObserver | undefined
const shapes = L.layerGroup()
const markers = L.layerGroup()
const vehicles = L.layerGroup()

function focus(points: Point[]) {
  if (!map || !points.length) return
  map.fitBounds(L.latLngBounds(points.map(latLng)), {padding: [38,45], maxZoom: 14, animate: false})
}

function reset() {
  const points = props.routes?.flatMap(route => route.path) ?? []
  if (points.length) focus(points)
  else if (props.zones.length) focus(props.zones.flatMap(boundary))
  else map?.setView(latLng(centre), 12)
}

function drawZones() {
  shapes.clearLayers()
  markers.clearLayers()
  for (const zone of props.zones) {
    if (props.draft && zone.id === props.selected) continue
    const chosen = zone.id === props.selected
    const interactive = !props.picking && !props.routes
    const polygon = L.polygon(boundary(zone).map(latLng), {
      color: zone.active ? colourFor(zone.id) : '#64748b', weight: chosen ? 3 : 2,
      dashArray: zone.active ? undefined : '6 5', fillOpacity: chosen ? .23 : .1, interactive,
    }).addTo(shapes)
    if (interactive) {
      const label = document.createElement('span')
      label.textContent = zone.name ?? ''
      polygon.bindTooltip(label, {sticky:true})
      polygon.on('click', () => emit('select', zone.id))
    }
  }
  if (props.draft) {
    const points = props.draft.map(latLng)
    const options = {color: '#0f5346', weight: 3, fillOpacity: .24, interactive:false}
    if (points.length >= 3) L.polygon(points, options).addTo(shapes)
    else if (points.length === 2) L.polyline(points,options).addTo(shapes)
    points.forEach((p,index) => {
      const icon = L.divIcon({className:'zone-vertex',iconSize:[18,18]})
      const marker = L.marker(p, {icon, draggable:true, title:String(index+1)}).addTo(markers)
      marker.on('dragend', () => emit('move', index, coordinate(marker.getLatLng())))
    })
  }
  if (props.pin) {
    L.circleMarker(latLng(props.pin), {radius:8, color:'#fff',weight:3, fillColor:'#183e36', fillOpacity:1,
      interactive:false}).addTo(markers)
  }
}

function drawRoutes() {
  vehicles.clearLayers()
  for (const route of props.routes ?? []) {
    const selected = props.currentRoute === route.id
    const path = route.path.map(latLng)
    const last = path[path.length-1]
    const color = route.color
    L.polyline(path, {weight:selected ? 9 : 6, color:'#fff',opacity:.95,interactive:false}).addTo(vehicles)
    L.polyline(path, {weight:selected ? 5 : 3, color,opacity:selected ? 1 : .7})
      .on('click', () => emit('route',route.id)).addTo(vehicles)
    L.circleMarker(path[0],{radius:4,color,fillColor:'#fff',fillOpacity:1}).addTo(vehicles)
    L.circleMarker(last,{radius:7,color:'#fff',fillColor:color,fillOpacity:1,weight:3}).addTo(vehicles)
    const badge = document.createElement('span')
    badge.style.backgroundColor = color
    badge.textContent = route.name
    const icon = L.divIcon({className:'vehicle-badge',html:badge,iconSize:[100,32],iconAnchor:[50,40]})
    L.marker(latLng(routePosition(route)), {icon,title:route.name,zIndexOffset:selected ? 500 : 0})
      .on('click', () => emit('route',route.id)).addTo(vehicles)
  }
}

function coordinate(point: L.LatLng): Point {
  return [Number(point.lng.toFixed(6)),Number(point.lat.toFixed(6))]
}

onMounted(() => {
  map = L.map(host.value!, {zoomControl:false,attributionControl:false,minZoom:3,maxZoom:17,zoomSnap:.25,
    doubleClickZoom:false,scrollWheelZoom:false,zoomAnimation:false}).setView(latLng(centre),12)
  localTiles(map).addTo(map)
  shapes.addTo(map)
  markers.addTo(map)
  vehicles.addTo(map)
  map.on('click',event => { if (props.picking) emit('pick',coordinate(event.latlng)) })
  resize = new ResizeObserver(() => map?.invalidateSize({pan:false}))
  resize.observe(host.value!)
  drawZones()
  drawRoutes()
  reset()
})
watch(() => [props.zones, props.selected, props.draft, props.pin, props.picking],drawZones,{deep:true})
watch(() => [props.routes,props.currentRoute],drawRoutes,{deep:true})
onBeforeUnmount(() => {
  resize?.disconnect()
  map?.remove()
  map = undefined
})
defineExpose({focus,reset})
</script>

<template>
  <div
    class="service-map"
    :class="{ picking }"
  >
    <div
      ref="host"
      :aria-label="t('Simulerad karta')"
    />
    <div class="map-tools">
      <button
        type="button"
        :title="t('Zooma in')"
        :aria-label="t('Zooma in')"
        @click="map?.zoomIn()"
      >
        <Plus :size="18" />
      </button>
      <button
        type="button"
        :title="t('Zooma ut')"
        :aria-label="t('Zooma ut')"
        @click="map?.zoomOut()"
      >
        <Minus :size="18" />
      </button>
      <button
        type="button"
        :title="t('Visa hela kartan')"
        :aria-label="t('Visa hela kartan')"
        @click="reset"
      >
        <LocateFixed :size="18" />
      </button>
    </div>
    <span class="mock-label">{{ t('Simulerad karta') }} · Stockholm</span>
    <slot />
  </div>
</template>

<style>
.service-map { position:relative; isolation:isolate; min-height: 450px; overflow:hidden; border-radius:var(--radius); border:1px solid var(--border); }
.service-map .leaflet-container { position:absolute; inset:0; z-index:0; background:#ece9df; }
.service-map.picking .leaflet-container { cursor:crosshair; }
.zone-vertex { border:3px solid #155547; border-radius:50%; background:white; box-shadow:0 1px 4px #1236; }
.vehicle-badge { display:grid; place-items:center; }
.vehicle-badge span { border:2px solid white; border-radius:18px; padding:5px 11px; color:white; font:600 12px 'Onest Variable',sans-serif; white-space:nowrap; box-shadow:0 3px 9px #1235; max-width:145px; text-overflow:ellipsis; overflow:hidden; }
.vehicle-badge::after { content:''; position:absolute; top:29px; border:7px solid transparent; border-top-color:white; }
.map-tools { display:grid; gap:4px; position:absolute; right:14px; top:14px; }
.map-tools button { display:grid; place-items:center; width:38px; min-height:38px; padding:0; background:var(--surface); box-shadow:0 2px 6px #1323; }
.map-tools button:hover { background:var(--wash); }
.mock-label { position:absolute; bottom:0; right:0; background:#fffd; color:#324843; padding:3px 9px; font-size:11px; border-radius:8px 0 0; pointer-events:none; }
.map-layout { display:grid; grid-template-columns:minmax(0,1fr) minmax(310px,32%); gap:var(--gap); align-items:stretch; }
.map-layout .service-map { min-height:clamp(480px,65vh,720px); }
.map-panel { min-width:0; display:flex; flex-direction:column; gap:16px; padding:20px; }
.map-panel h2 { display:flex; align-items:center; gap:8px; }
.map-panel p, .map-panel small { color:var(--muted); }
.map-panel .ops-actions { margin-top:auto; }
.map-panel .ops-check { display:flex; align-items:center; gap:9px; }
.map-panel input[type=checkbox] { accent-color:var(--accent); width:16px; height:16px; }
.map-panel button, .map-action { display:flex; gap:7px; justify-content:center; align-items:center; }
.map-action { min-height:44px; border-radius:10px; padding-inline:16px; }
.map-panel .map-row { display:flex; gap:12px; text-align:left; padding:14px; align-items:center; justify-content:flex-start; border-radius:14px; }
.map-row > span:nth-child(2) { flex:1; min-width:0; overflow-wrap:anywhere; }
.map-row small { display:block; font-size:12px; margin-top:3px; }
.map-row[aria-pressed=true],.map-row:hover { background:var(--wash); border-color:var(--accent); }
.map-swatch { height:12px; width:12px; border-radius:50%; background:var(--accent); flex-shrink:0; }
.map-inset { position:absolute; top:14px; left:14px; display:flex; align-items:center; gap:8px; max-width:calc(100% - 86px); background:var(--surface); padding:9px 12px; box-shadow:0 2px 8px #1322; border-radius:10px; font-weight:500; font-size:13px; }
.map-inset input { accent-color:var(--accent); }
@media (max-width: 1050px) {
  .map-layout { grid-template-columns:minmax(0,1fr); }
  .map-layout .service-map { min-height:clamp(330px,49vh,480px); }
}
@media (prefers-color-scheme:dark) {
  .workspace[data-theme=system] .leaflet-tile-pane { filter:invert(1) hue-rotate(170deg) brightness(1.55) saturate(.7); }
}
.workspace[data-theme=dark] .leaflet-tile-pane { filter:invert(1) hue-rotate(170deg) brightness(1.55) saturate(.7); }
</style>
