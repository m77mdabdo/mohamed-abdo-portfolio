/* Advertising pixels, loaded only when the ads dashboard switched at least one platform on.
   The page passes public IDs and event names as JSON (#tracking-config); script code never comes from
   the dashboard. With the cookie banner on, nothing loads until the visitor accepts. Each lead gets one
   event ID shared by the browser pixel and the server-side API, so platforms count it once. */

type Platforms = Partial<Record<'meta' | 'ga4' | 'google_ads' | 'gtm' | 'tiktok' | 'snapchat', { id: string; lead?: string; label?: string }>>
interface Config { platforms: Platforms; consent: boolean; contactClicks: boolean; locale: string }

declare global {
  interface Window {
    fbq?: any; _fbq?: any; dataLayer?: any[]; gtag?: (...args: any[]) => void; ttq?: any; snaptr?: any
    TiktokAnalyticsObject?: string
  }
}

const CONSENT = 'ma_consent'
const el = document.getElementById('tracking-config')
const cfg: Config | null = el ? JSON.parse(el.textContent || 'null') : null
let started = false

function cookie(name: string): string | null {
  const m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'))
  return m ? decodeURIComponent(m[1]) : null
}

function setConsent(value: 'granted' | 'denied') {
  const secure = location.protocol === 'https:' ? '; Secure' : ''
  document.cookie = `${CONSENT}=${value}; Max-Age=${60 * 60 * 24 * 180}; Path=/; SameSite=Lax${secure}`
}

function load(src: string) {
  const s = document.createElement('script')
  s.async = true
  s.src = src
  document.head.appendChild(s)
}

function gtagStub() {
  window.dataLayer = window.dataLayer || []
  // gtag must push the arguments object itself, not an array copy
  // eslint-disable-next-line prefer-rest-params
  window.gtag = window.gtag || function () { window.dataLayer!.push(arguments) }
}

function start(c: Config) {
  if (started) return
  started = true
  const p = c.platforms

  if (p.meta) {
    if (!window.fbq) {
      const n: any = (window.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments) })
      if (!window._fbq) window._fbq = n
      n.push = n; n.loaded = true; n.version = '2.0'; n.queue = []
      load('https://connect.facebook.net/en_US/fbevents.js')
    }
    window.fbq('init', p.meta.id)
    window.fbq('track', 'PageView')
  }

  if (p.ga4 || p.google_ads) {
    gtagStub()
    const first = (p.ga4 || p.google_ads)!.id
    load('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(first))
    window.gtag!('js', new Date())
    if (p.ga4) window.gtag!('config', p.ga4.id)
    if (p.google_ads) window.gtag!('config', p.google_ads.id)
  }

  if (p.gtm) {
    window.dataLayer = window.dataLayer || []
    window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' })
    load('https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(p.gtm.id))
  }

  if (p.tiktok) {
    const t = 'ttq'
    window.TiktokAnalyticsObject = t
    const ttq: any = (window.ttq = window.ttq || [])
    ttq.methods = ['page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie', 'holdConsent', 'revokeConsent', 'grantConsent']
    ttq.setAndDefer = (o: any, m: string) => { o[m] = function () { o.push([m].concat(Array.prototype.slice.call(arguments, 0))) } }
    for (const m of ttq.methods) ttq.setAndDefer(ttq, m)
    ttq.instance = (id: string) => { const e = ttq._i[id] || []; for (const m of ttq.methods) ttq.setAndDefer(e, m); return e }
    ttq.load = (id: string, opts?: any) => {
      const r = 'https://analytics.tiktok.com/i18n/pixel/events.js'
      ttq._i = ttq._i || {}; ttq._i[id] = []; ttq._i[id]._u = r
      ttq._t = ttq._t || {}; ttq._t[id] = +new Date()
      ttq._o = ttq._o || {}; ttq._o[id] = opts || {}
      load(r + '?sdkid=' + encodeURIComponent(id) + '&lib=' + t)
    }
    ttq.load(p.tiktok.id)
    ttq.page()
  }

  if (p.snapchat) {
    if (!window.snaptr) {
      const a: any = (window.snaptr = function () { a.handleRequest ? a.handleRequest.apply(a, arguments) : a.queue.push(arguments) })
      a.queue = []
      load('https://sc-static.net/scevent.min.js')
    }
    window.snaptr('init', p.snapchat.id, {})
    window.snaptr('track', 'PAGE_VIEW')
  }
}

function lead(c: Config, id: string) {
  if (!started) return
  const p = c.platforms
  if (p.meta?.lead) window.fbq?.('track', p.meta.lead, {}, { eventID: id })
  if (p.ga4?.lead) window.gtag?.('event', p.ga4.lead, { event_id: id })
  if (p.google_ads?.label) window.gtag?.('event', 'conversion', { send_to: `${p.google_ads.id}/${p.google_ads.label}`, transaction_id: id })
  if (p.gtm?.lead) window.dataLayer?.push({ event: p.gtm.lead, event_id: id })
  if (p.tiktok?.lead) window.ttq?.track(p.tiktok.lead, {}, { event_id: id })
  if (p.snapchat?.lead) window.snaptr?.('track', p.snapchat.lead, { client_dedup_id: id })
}

function contactClick(c: Config) {
  if (!started) return
  const p = c.platforms
  if (p.meta) window.fbq?.('track', 'Contact')
  if (p.ga4) window.gtag?.('event', 'contact')
  if (p.tiktok) window.ttq?.track('Contact')
  if (p.gtm) window.dataLayer?.push({ event: 'contact_click' })
}

function banner(c: Config) {
  const box = document.getElementById('consent')
  if (!box) return
  box.hidden = false
  const close = (value: 'granted' | 'denied') => {
    setConsent(value)
    box.hidden = true
    if (value === 'granted') start(c)
  }
  box.querySelector('[data-consent="accept"]')?.addEventListener('click', () => close('granted'))
  box.querySelector('[data-consent="reject"]')?.addEventListener('click', () => close('denied'))
}

if (cfg && Object.keys(cfg.platforms).length) {
  const choice = cookie(CONSENT)
  if (!cfg.consent || choice === 'granted') start(cfg)
  else if (choice !== 'denied') banner(cfg)

  document.addEventListener('site:lead', (e: Event) => lead(cfg, String((e as CustomEvent).detail?.id || '')))
  if (cfg.contactClicks) {
    document.addEventListener('click', (e: MouseEvent) => {
      const a = (e.target as Element | null)?.closest?.('a[href]') as HTMLAnchorElement | null
      if (a && /^(tel:|mailto:|https:\/\/wa\.me\/|https:\/\/api\.whatsapp\.com\/)/.test(a.href)) contactClick(cfg)
    }, { capture: true })
  }
}

export {}
