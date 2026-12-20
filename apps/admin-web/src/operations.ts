import { language, t } from './i18n'
import { ApiError, requestAdmin } from './api'

export type Entity = 'categories' | 'services' | 'addons' | 'staff' | 'vans' | 'customers' | 'areas'
export type State = 'scheduled' | 'on_the_way' | 'arrived' | 'completed' | 'cancelled' | 'no_show'

export interface Hours {
  days: number[]
  open: string
  close: string
  breakStart: string | null
  breakEnd: string | null
  closedDates: string[]
}

// Map inputs use GeoJSON longitude, latitude order.
export type Point = [number, number]

export interface RecordRow {
  id: number
  active: number
  version: number
  name?: string
  display_name?: string
  can_practice?: number
  can_drive?: number
  schedule?: Hours
  kind?: 'treatment' | 'consultation'
  service_id?: number
  category_id?: number | null
  duration_minutes?: number
  price_ore?: number
  vat_basis_points?: number | null
  eligible_staff?: number[]
  email?: string | null
  phone?: string | null
  marketing?: number
  boundary?: Point[] | null
  service_ids?: number[]
  south?: number | string
  north?: number | string
  west?: number | string
  east?: number | string
}

export interface Policy {
  version: number
  advance_days: number
  travel_minutes: number
  preparation_minutes: number
  parking_minutes: number
  cleanup_minutes: number
  cancel_hours: number
  reschedule_hours: number
  deposit_ore: number
  no_show_fee_ore: number
  reminder_hours: number[]
  notification_channel: 'email' | 'sms'
  send_review: boolean
}

export type MasterData = Record<Entity, RecordRow[]> & { policy: Policy }

export interface Appointment {
  id: number
  customer_id: number
  service_id: number
  practitioner_id: number
  van_id: number | null
  driver_id: number | null
  kind: 'treatment' | 'consultation'
  service_name: string
  customer_name: string
  practitioner_name: string
  driver_name: string | null
  van_name: string | null
  address: string | null
  latitude: number | string | null
  longitude: number | string | null
  starts_at: string
  ends_at: string
  addons: { id: number; name: string; duration_minutes: number; price_ore: number }[]
  booked_ore: number
  deposit_ore: number
  status: State
  version: number
  payment_status: 'paid' | 'declined' | 'refunded' | null
}

export interface Journey {
  van_id: number
  latitude: string | number
  longitude: string | number
  version: number
  starts_at: string
  valid_until: string
  appointment_id: number
  progress: number
  updated_at: string
  van: string
  driver: string
  area: string
  eta_minutes: number
}

export interface Message {
  id: number
  appointment_id: number
  available_at: string
  state: string
  attempts: number
  template: string
  channel: string
}

export interface Report {
  total: number
  statuses: Record<State, number>
  daily_value_ore: Record<string, number>
  daily_paid_ore: Record<string, number>
  daily_refunded_ore: Record<string, number>
  daily: Record<string, Record<State, number>> | []
  services: Record<string, { visits: number; minutes: number }> | []
  vans: Record<string, { visits: number; minutes: number }> | []
  practitioners: Record<string, { visits: number; minutes: number }> | []
  booked_ore: number
  mock_paid_ore: number
  mock_refunded_ore: number
  recorded_revenue_ore: number | null
  communications: { state: string; count: number }[]
  van_options: { id: number; name: string }[]
  staff_options: { id: number; name: string }[]
}

export const statusNames: Record<State, string> = {
  scheduled: 'Bokad', on_the_way: 'På väg', arrived: 'Framme',
  completed: 'Genomförd', cancelled: 'Avbokad', no_show: 'Utebliven',
}

export const paymentNames = {
  paid: 'Testdeposition registrerad', declined: 'Testbetalning nekad', refunded: 'Teståterbetalning',
}

export const notificationNames: Record<string, string> = {
  appointment_confirmed: 'Bekräftelse', appointment_updated: 'Bokningsändring',
  appointment_reminder: 'Påminnelse', appointment_cancelled: 'Avbokning', review_request: 'Omdömesförfrågan',
}

export const deliveryNames: Record<string, string> = {
  pending: 'Köad', running: 'Behandlas', completed: 'Levererad i simulatorn', dead: 'Misslyckad', cancelled: 'Avbruten',
}

export const money = (ore: number) => new Intl.NumberFormat('sv-SE', {
  style: 'currency', currency: 'SEK',
}).format(ore / 100)

export function stockholmInput(date = new Date()): string {
  return date.toLocaleString('sv-SE', { timeZone: 'Europe/Stockholm', hour12: false }).slice(0, 16).replace(' ', 'T')
}

export const fromUtc = (date: string) => new Date(date.replace(' ', 'T').replace(/(\.\d{3})\d+/, '$1') + 'Z')
export const stockholmLabel = (date: string) => stockholmInput(fromUtc(date)).replace('T', ' ')
export const today = () => stockholmInput().slice(0, 10)
export function daysAfter(date: string, days: number): string {
  const utc = new Date(`${date}T12:00:00Z`)
  utc.setUTCDate(utc.getUTCDate() + days)
  return utc.toISOString().slice(0, 10)
}
export const recordName = (row: RecordRow) => row.name ?? row.display_name ?? ''
export const canConfigure = (role: string) => role === 'owner' || role === 'operations'
export const canReport = (role: string) => canConfigure(role) || role === 'accountant'

export function problem(error: unknown, fallback: string, expired: () => void) {
  if (error instanceof ApiError && error.status === 401) {
    expired()
    return ''
  }
  if (error instanceof ApiError && error.detail) {
    const detail = error.detail
    if (language.value === 'en' && t(detail) === detail) return fallback
    return detail
  }
  return fallback
}

export function query(filters: Record<string, string>): string {
  return new URLSearchParams(Object.entries(filters).filter(([, value]) => value !== '')).toString()
}

export const ops = {
  data: () => requestAdmin<MasterData>('operations/data'),
  calendar: (filters: Record<string, string>) =>
    requestAdmin<{ appointments: Appointment[] }>(`operations/appointments?${query(filters)}`),
  fleet: () => requestAdmin<{ journeys: Journey[] }>('operations/fleet'),
  messages: () => requestAdmin<{ messages: Message[] }>('operations/notifications'),
  report: (filters: Record<string, string>) => requestAdmin<Report>(`operations/reports?${query(filters)}`),
  write<T = void>(endpoint: string, token: string, payload: object = {}, method = 'POST') {
    return requestAdmin<T>(`operations/${endpoint}`, {
      method,
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
      body: JSON.stringify(payload),
    })
  },
}
