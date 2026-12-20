import L from 'leaflet'
import type { Point, RecordRow } from './operations'

// Local illustrative geography for testing without contacting tile or routing services.
export const centre: Point = [18.056, 59.336]
export const colours = ['#127961', '#8554bb', '#c56b22', '#2267b4', '#b23f6a']
export const colourFor = (id: number) => colours[(id - 1) % colours.length]
export const latLng = ([lng, lat]: Point): L.LatLngTuple => [lat, lng]
export function boundary(area: RecordRow): Point[] {
  if (area.boundary) return area.boundary
  const [west, south, east, north] = [area.west, area.south, area.east, area.north].map(Number)
  return [[west,south],[east,south],[east,north],[west,north]]
}

export interface MapRoute {
  id: number
  name: string
  path: Point[]
  color: string
  progress: number
}

export function routePosition(route: MapRoute): Point {
  const step = route.progress / 100 * (route.path.length - 1)
  const start = Math.floor(step)
  const a = route.path[start]
  const b = route.path[start + 1] ?? a
  return [a[0] + (b[0]-a[0]) * (step-start), a[1] + (b[1]-a[1]) * (step-start)]
}

const water: Point[][] = [
  [[17.67,59.336],[17.874,59.331],[17.964,59.329],[17.996,59.336],[18.017,59.329],[18.042,59.328],
    [18.064,59.326],[18.086,59.329],[18.095,59.333],[18.124,59.332],[18.139,59.346],[18.175,59.36],
    [18.219,59.354],[18.42,59.366],[18.42,59.315],[18.21,59.326],[18.16,59.309],[18.091,59.315],
    [18.068,59.32],[18.03,59.319],[18.014,59.312],[17.983,59.316],[17.947,59.308],[17.67,59.297]],
  [[18.003,59.37],[18.017,59.376],[18.023,59.385],[18.044,59.393],[18.054,59.372],[18.043,59.363],[18.039,59.355],[18.033,59.37]],
  [[17.933,59.363],[17.975,59.358],[18.003,59.354],[18.019,59.343],[18.039,59.337],[18.047,59.328],
    [18.041,59.326],[18.033,59.335],[18.013,59.341],[17.999,59.35],[17.956,59.353]],
  [[18.029,59.316],[18.045,59.304],[18.082,59.302],[18.111,59.307],[18.089,59.295],[18.064,59.298],[18.041,59.301]],
]
const islands: Point[][] = [
  [[18.063,59.326],[18.069,59.329],[18.078,59.325],[18.077,59.321],[18.069,59.32]],
  [[18.092,59.328],[18.112,59.33],[18.14,59.333],[18.156,59.326],[18.136,59.323],[18.112,59.322]],
  [[17.96,59.324],[17.989,59.332],[18.013,59.325],[18.008,59.32],[17.985,59.317]],
]
const parks: Point[][] = [
  [[17.92,59.4],[17.95,59.372],[17.957,59.385],[17.993,59.392],[17.991,59.407]],
  [[18.001,59.386],[18.022,59.388],[18.043,59.361],[18.028,59.354],[18.015,59.367]],
  [[18.051,59.394],[18.091,59.404],[18.12,59.373],[18.104,59.351],[18.084,59.354],[18.064,59.364]],
  [[18.095,59.345],[18.113,59.354],[18.144,59.346],[18.129,59.329],[18.117,59.333]],
  [[18.099,59.29],[18.143,59.308],[18.196,59.293],[18.18,59.263],[18.112,59.269]],
  [[17.93,59.295],[17.99,59.312],[17.999,59.295],[17.96,59.285]],
  [[18.031,59.314],[18.043,59.313],[18.057,59.306],[18.042,59.303]],
  [[17.937,59.35],[17.964,59.349],[17.969,59.338],[17.931,59.333]],
]
const roads: Point[][] = [
  [[17.945,59.244],[17.995,59.29],[18.01,59.313],[18.006,59.333],[18.017,59.344],[18.041,59.354],[18.018,59.38],[18.006,59.423]],
  [[17.878,59.388],[17.974,59.371],[18.016,59.354],[18.055,59.345],[18.07,59.333],[18.066,59.318],[18.075,59.3],[18.1,59.25]],
  [[17.898,59.343],[17.968,59.344],[18.02,59.332],[18.039,59.334],[18.06,59.33],[18.085,59.335],[18.119,59.362],[18.162,59.369]],
  [[17.935,59.301],[18.008,59.29],[18.047,59.297],[18.078,59.29],[18.123,59.305],[18.217,59.31]],
  [[18.003,59.378],[18.032,59.357],[18.068,59.35],[18.095,59.344],[18.118,59.345]],
  [[17.974,59.329],[18.036,59.32],[18.067,59.318],[18.094,59.31],[18.12,59.305]],
]
const labels: [string, number, number, number][] = [
  ['Stockholm',18.068,59.331,8],['Solna',18.004,59.366,10],['Södermalm',18.064,59.31,11],
  ['Kungsholmen',18.018,59.331,12],['Östermalm',18.101,59.343,12],['Vasastan',18.053,59.347,12],
  ['Nacka',18.16,59.31,10],['Bromma',17.94,59.345,10],['Årsta',18.046,59.295,12],
  ['Lidingö',18.148,59.363,11],['Sundbyberg',17.954,59.37,12],['Djurgården',18.127,59.327,12],
  ['Gamla stan',18.071,59.324,13],['Hagaparken',18.035,59.365,13],['Gröndal',18.005,59.314,13],
  ['Liljeholmen',18.016,59.307,12],['Norrmalm',18.062,59.339,13],['Gärdet',18.111,59.349,13],
  ['Hammarby',18.101,59.304,12],['Råsunda',17.99,59.372,13],['Mälaren',17.962,59.322,11],
]

export function localTiles(map: L.Map) {
  class LocalTiles extends L.GridLayer {
    override createTile(coords: L.Coords) {
      const canvas = document.createElement('canvas')
      const size = this.getTileSize().x
      const density = Math.min(2, window.devicePixelRatio)
      canvas.width = canvas.height = size*density
      const ctx = canvas.getContext('2d')!
      ctx.scale(density,density)
      const project = (p: Point) => map.project(latLng(p), coords.z).subtract([coords.x*size,coords.y*size])
      const scale = 2 ** (coords.z - 12)
      ctx.fillStyle = '#eeeae1'
      ctx.fillRect(0,0,size,size)
      ctx.lineJoin = 'round'
      function path(points: Point[], color: string, width = 0) {
        ctx.beginPath()
        for (const point of points) {
          const {x,y} = project(point)
          ctx.lineTo(x,y)
        }
        if (width) {
          ctx.lineWidth = width
          ctx.strokeStyle = color
          ctx.stroke()
        } else {
          ctx.fillStyle = color
          ctx.fill()
        }
      }
      // Street grids are synthetic and use the same world origin on adjacent tiles.
      if (coords.z >= 11) {
        const origin = project(centre)
        ctx.save()
        ctx.translate(origin.x,origin.y)
        const interval = Math.min(42, 15*scale)
        const length = Math.max(Math.abs(origin.x),Math.abs(origin.y))*2 + size*2
        ctx.rotate(-0.31)
        const left = Math.floor((-origin.x*.952 + origin.y*.305 - 2*size)/interval)
        const top = Math.floor((-origin.y*.952 - origin.x*.305 - 2*size)/interval)
        ctx.strokeStyle = '#fffdf9'
        for (let i=0; i < 4*size/interval; i++) {
          ctx.lineWidth = (left+i)%5 ? 1.4 : 3.4
          ctx.beginPath()
          ctx.moveTo((left+i)*interval,-length)
          ctx.lineTo((left+i)*interval,length)
          ctx.stroke()
          ctx.lineWidth = (top+i)%4 ? 1.5 : 3.4
          ctx.beginPath()
          ctx.moveTo(-length,(top+i)*interval)
          ctx.lineTo(length,(top+i)*interval)
          ctx.stroke()
        }
        ctx.restore()
      }
      for (const p of parks) path(p,'#cfe2bd')
      for (const p of water) path(p,'#add4e4')
      for (const p of islands) path(p,'#e5edcf')
      for (const p of roads) path(p,'#d7c8ac',Math.min(10,5*Math.sqrt(scale)))
      for (const p of roads) path(p,'#fffcf4',Math.min(8,3.3*Math.sqrt(scale)))
      ctx.textAlign = 'center'
      ctx.textBaseline = 'middle'
      for (const [label,lng,lat,zoom] of labels) {
        if (coords.z < zoom) continue
        const {x,y} = project([lng,lat])
        ctx.font = label === 'Stockholm' ? '600 18px system-ui' : '500 12px system-ui'
        ctx.strokeStyle = '#fffcf3'
        ctx.lineWidth = 3
        ctx.strokeText(label,x,y)
        ctx.fillStyle = '#526860'
        ctx.fillText(label,x,y)
      }
      return canvas
    }
  }
  return new LocalTiles({ tileSize: 512, noWrap: true })
}
