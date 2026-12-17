#!/usr/bin/env python3
"""Draws one preview poster per captive-portal template (11 layouts x 5 skins = 55) into
public_html/assets/hotspot-themes/<layout>-<skin>.svg — the images the reseller console shows in its
theme gallery (HotspotTemplates::previewImage()). Each poster is a miniature of that design in that
skin: same palette, same arrangement (hero band, bundle cards, pay button), so what the reseller picks
is what the customer sees. Hand-drawn SVG, a few KB each, no external assets.

Palettes mirror App\\Support\\HotspotTemplates::SKINS; tests/Feature/HotspotTemplatesTest.php fails if a
template has no poster. Re-run after changing a skin or a layout:  python3 scripts/generate_hotspot_theme_previews.py
"""
from __future__ import annotations

import pathlib

OUT = pathlib.Path(__file__).resolve().parent.parent / 'public_html' / 'assets' / 'hotspot-themes'

SKINS = {
    'blue':    dict(primary='#0754e8', accent='#ffd315', bg='#f4f7ff', dark='#071b57', ink='#0d1b3a', muted='#5c6b88', card='#ffffff', line='#e2e8f4', glow='#9db9ff', soft='#eaf0ff'),
    'emerald': dict(primary='#0f8a4f', accent='#ffe27a', bg='#f2fbf5', dark='#063d22', ink='#07301c', muted='#4f6b5c', card='#ffffff', line='#dcefe3', glow='#8ce6b4', soft='#e6f7ed'),
    'sunset':  dict(primary='#d9480f', accent='#ffd166', bg='#fff6ef', dark='#4a1a05', ink='#3d1504', muted='#7d5a48', card='#fffdfa', line='#f6e0d2', glow='#ffb37a', soft='#ffe9db'),
    'violet':  dict(primary='#5f3dc4', accent='#ff922b', bg='#f7f4ff', dark='#2b1a5e', ink='#241650', muted='#665a86', card='#ffffff', line='#e6e0f7', glow='#c0aaff', soft='#efe9ff'),
    'mono':    dict(primary='#1f2937', accent='#22d3ee', bg='#f3f4f6', dark='#0b1220', ink='#111827', muted='#5b6472', card='#ffffff', line='#e2e6ec', glow='#8fd8e8', soft='#e9edf2'),
}
LAYOUTS = ['classic', 'split', 'cards', 'store', 'minimal', 'night', 'corporate', 'playful', 'advert', 'voucher', 'hotel']

W, H = 400, 500          # poster
PX, PY, PW, PH = 104, 54, 192, 404   # phone body
SX, SY, SW, SH = PX + 7, PY + 12, PW - 14, PH - 22   # screen


def esc(text: str) -> str:
    return text.replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;')


def rect(x, y, w, h, r, fill, extra=''):
    return (f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="{r}" fill="{fill}"'
            + (f' {extra}' if extra else '') + '/>')


def text(x, y, s, size, fill, weight='400', anchor='start', font='Arial, Helvetica, sans-serif', extra=''):
    return (f'<text x="{x}" y="{y}" font-family="{font}" font-size="{size}" font-weight="{weight}" '
            f'fill="{fill}" text-anchor="{anchor}"{(" " + extra) if extra else ""}>{esc(s)}</text>')


class Poster:
    """Tiny drawing surface for one theme; coordinates are absolute inside the poster."""

    def __init__(self, layout: str, skin: str):
        self.layout, self.skin, self.p = layout, skin, SKINS[skin]
        self.parts: list[str] = []
        self.uid = f'{layout}-{skin}'

    # -- primitives -------------------------------------------------------
    def add(self, svg: str) -> None:
        self.parts.append(svg)

    def pill(self, x, y, w, h, fill, extra=''):
        self.add(rect(x, y, w, h, h / 2, fill, extra))

    def gradient(self, x, y, w, h, r, horizontal=True):
        a, b = self.p['primary'], self.p['dark']
        stops = (f'<stop offset="0" stop-color="{a}"/><stop offset="1" stop-color="{b}"/>' if horizontal
                 else f'<stop offset="0" stop-color="{b}"/><stop offset="1" stop-color="{a}"/>')
        gid = f'g-{self.uid}'
        self.add(f'<defs><linearGradient id="{gid}" x1="0" y1="0" x2="1" y2="1">{stops}</linearGradient></defs>')
        self.add(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="{r}" fill="url(#{gid})"/>')

    def card(self, x, y, w, h, name, meta, price, dark=False, badge=None, cta=None, vertical=False):
        p = self.p
        fill = '#16203c' if dark else p['card']
        line = p['line']
        self.add(rect(x, y, w, h, 11, fill, f'stroke="{line}"'))
        if badge:
            bw = 34
            self.add(rect(x + w - bw - 5, y - 5, bw, 11, 6, p['accent']))
            self.add(text(x + w - bw / 2 - 5, y + 3, badge, 5.5, '#1a1a1a', '800', 'middle'))
        ink = '#ffffff' if dark else p['ink']
        muted = '#a8b5d8' if dark else p['muted']
        if vertical:
            self.add(text(x + 9, y + 17, name, 8.5, ink, '700'))
            self.add(text(x + 9, y + 27, meta, 6, muted))
            self.add(text(x + 9, y + h - 9, price, 11, p['accent'] if dark else p['primary'], '800'))
            if cta:
                self.add(rect(x + 9, y + h - 26, w - 18, 15, 5, p['primary'] if not dark else p['accent']))
                self.add(text(x + w / 2, y + h - 16, cta, 6, '#ffffff' if not dark else '#1a1a1a', '700', 'middle'))
            return
        self.add(text(x + 9, y + 16, name, 8.5, ink, '700'))
        self.add(text(x + 9, y + 26, meta, 6, muted))
        self.add(text(x + w - 9, y + 21, price, 9.5, p['accent'] if dark else p['primary'], '800', 'end'))
        self.add(f'<path d="M{x + w - 11} {y + h / 2 - 3} l3 3 l-3 3" fill="none" stroke="{p["accent"] if dark else p["primary"]}" stroke-width="1.4" stroke-linecap="round"/>')

    def cta(self, x, y, w, label='Pay with M-Pesa', h=22):
        self.gradient(x, y, w, h, 7)
        self.add(text(x + w / 2, y + h / 2 + 3, label, 7.5, '#ffffff', '700', 'middle'))

    def field(self, x, y, w, label, placeholder, h=17):
        p = self.p
        self.add(text(x, y - 3, label, 5.5, p['muted'], '700'))
        self.add(rect(x, y, w, h, 4, p['card'], f'stroke="{p["line"]}"'))
        self.add(text(x + 5, y + h / 2 + 2, placeholder, 6, p['muted'], '400'))

    def chips(self, x, y, n=3, w=48, dark=False, labels=None):
        p = self.p
        for i in range(n):
            fill = 'rgba(255,255,255,.14)' if dark else p['soft']
            self.pill(x + i * (w + 4), y, w, 10, fill, f'stroke="{p["line"]}"' if not dark else '')
            if labels and i < len(labels):
                self.add(text(x + i * (w + 4) + w / 2, y + 7, labels[i], 5,
                              '#ffffff' if dark else p['ink'], '700', 'middle'))

    def header(self, name='Kahawa WiFi', y=SY + 22, dark=False, serif=False):
        p = self.p
        font = 'Georgia, serif' if serif else 'Arial, Helvetica, sans-serif'
        self.add(f'<circle cx="{SX + 11}" cy="{y - 3}" r="7.5" fill="{p["primary"]}"/>')
        self.add(text(SX + 11, y, '◉', 7, '#ffffff', '700', 'middle', font))
        self.add(text(SX + 24, y, name, 9, '#ffffff' if dark else p['dark'], '700', 'start', font,
                      'letter-spacing="0.4"' if serif else ''))

    def skeleton(self, x, y, w, lines=2, dark=False):
        p = self.p
        for i in range(lines):
            self.add(rect(x, y + i * 8, w if i == 0 else w * 0.72, 4, 2,
                          p['line'] if not dark else '#25325a', 'opacity=".75"'))

    # -- layouts ----------------------------------------------------------
    def draw(self) -> str:
        p, x, w = self.p, SX, SW
        getattr(self, 'lay_' + self.layout)()
        body = ''.join(self.parts)
        line, dark = p['line'], p['dark']
        handset = '#101a30' if self.layout == 'night' else p['card']
        edge = '#25325a' if self.layout == 'night' else line
        phone = rect(PX, PY, PW, PH, 26, handset, f'stroke="{edge}" filter="url(#shadow-{self.uid})"')
        bezel = rect(PX, PY, PW, PH, 26, 'none', f'stroke="{edge}" stroke-width="1.5"')
        return (
            f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" width="{W}" height="{H}" '
            f'role="img" aria-label="{self.layout} portal design, {self.skin} colours">'
            f'<defs>'
            f'<clipPath id="screen-{self.uid}"><rect x="{SX}" y="{SY}" width="{SW}" height="{SH}" rx="16"/></clipPath>'
            f'<filter id="shadow-{self.uid}" x="-30%" y="-20%" width="160%" height="160%">'
            f'<feDropShadow dx="0" dy="10" stdDeviation="12" flood-color="{dark}" flood-opacity=".28"/></filter>'
            f'</defs>'
            f'{rect(0, 0, W, H, 0, p["bg"])}'
            f'<circle cx="46" cy="26" r="150" fill="{p["glow"]}" opacity=".38"/>'
            f'<circle cx="372" cy="96" r="118" fill="{p["accent"]}" opacity=".16"/>'
            f'<circle cx="60" cy="474" r="120" fill="{p["primary"]}" opacity=".12"/>'
            f'{phone}'
            f'<g clip-path="url(#screen-{self.uid})">{rect(SX, SY, SW, SH, 16, p["bg"])}{body}</g>'
            f'{bezel}'
            f'</svg>'
        )

    # classic — hero band with the bundles, payment card beside it
    def lay_classic(self):
        self.header()
        self.chips(SX + 8, SY + 34, 3, 48, labels=['M-Pesa', 'Instant', 'Voucher'])
        self.gradient(SX + 8, SY + 52, SW - 16, 58, 11)
        self.add(text(SX + 16, SY + 70, 'Get online in seconds', 8, '#ffffff', '700'))
        self.add(text(SX + 16, SY + 80, 'Pick a bundle, pay with M-Pesa', 6, 'rgba(255,255,255,.85)'))
        self.card(SX + 16, SY + 88, SW - 32, 30, '1 Hour', '5 Mbps · Unlimited', 'KES 50')
        y = SY + 128
        self.add(rect(SX + 8, y, SW - 16, 118, 11, self.p['card'], f'stroke="{self.p["line"]}"'))
        self.add(text(SX + 16, y + 15, 'Pay with M-Pesa', 7.5, self.p['dark'], '700'))
        self.field(SX + 16, y + 26, SW - 32, 'Mobile number', '07…')
        self.field(SX + 16, y + 56, SW - 32, 'Bundle', '1 Hour · KES 50')
        self.cta(SX + 16, y + 84, SW - 32)
        self.card(SX + 16, SY + 258, SW - 32, 30, 'Daily', '10 Mbps · 1 day', 'KES 200')
        self.skeleton(SX + 16, SY + 300, SW - 32, 2)

    # split — brand panel + form
    def lay_split(self):
        self.header()
        self.gradient(SX + 8, SY + 34, SW - 16, 76, 12)
        self.add(text(SX + 16, SY + 52, 'Kahawa WiFi', 9, '#ffffff', '700'))
        self.add(text(SX + 16, SY + 64, 'High-speed Wi-Fi for guests', 6, 'rgba(255,255,255,.85)'))
        self.add(text(SX + 16, SY + 96, '⌁', 18, self.p['accent'], '700'))
        y = SY + 122
        self.add(rect(SX + 8, y, SW - 16, 130, 11, self.p['card'], f'stroke="{self.p["line"]}"'))
        self.field(SX + 16, y + 16, SW - 32, 'Bundle', 'Daily · 10 Mbps')
        self.field(SX + 16, y + 46, SW - 32, 'Mobile number', '07…')
        self.field(SX + 16, y + 76, SW - 32, 'Payment method', 'M-Pesa (STK push)')
        self.cta(SX + 16, y + 102, SW - 32)
        self.card(SX + 16, SY + 262, SW - 32, 30, 'Weekly', '12 Mbps · 7 days', 'KES 800')
        self.skeleton(SX + 16, SY + 304, SW - 32, 2)

    # cards — hero band then a grid of bundle cards
    def lay_cards(self):
        self.header()
        self.chips(SX + 8, SY + 34, 3, 48, labels=['M-Pesa', 'Instant', 'Voucher'])
        self.gradient(SX + 8, SY + 52, SW - 16, 34, 10)
        self.add(text(SX + 16, SY + 74, 'Choose a bundle', 8.5, '#ffffff', '700'))
        cw = (SW - 24) // 2
        self.card(SX + 8, SY + 94, cw, 62, '1 Hour', '5 Mbps', 'KES 50', cta='Buy', vertical=True)
        self.card(SX + 16 + cw, SY + 94, cw, 62, 'Daily', '10 Mbps', 'KES 200', cta='Buy', vertical=True)
        self.card(SX + 8, SY + 164, cw, 62, 'Weekly', '12 Mbps', 'KES 800', cta='Buy', vertical=True)
        self.card(SX + 16 + cw, SY + 164, cw, 62, 'Monthly', '20 Mbps', 'KES 2500', cta='Buy', vertical=True)
        self.cta(SX + 8, SY + 240, SW - 16, 'Pay with M-Pesa')
        self.skeleton(SX + 8, SY + 274, SW - 16, 2)

    # store — price-first shop window with category tabs and badges
    def lay_store(self):
        self.header()
        self.gradient(SX + 8, SY + 34, SW - 16, 40, 11)
        self.add(text(SX + 16, SY + 52, 'Choose an internet package', 7.5, '#ffffff', '700'))
        self.add(text(SX + 16, SY + 64, 'Fast · Reliable · Affordable', 6, 'rgba(255,255,255,.85)'))
        self.chips(SX + 8, SY + 82, 3, 44, labels=['Hourly', 'Daily', 'Weekly'])
        cw = (SW - 24) // 2
        self.card(SX + 8, SY + 102, cw, 78, '1 Hour', '5 Mbps · 60 min', 'KES 50', badge='Popular', cta='Buy with M-Pesa', vertical=True)
        self.card(SX + 16 + cw, SY + 102, cw, 78, 'Daily', '10 Mbps · 1 day', 'KES 200', cta='Buy with M-Pesa', vertical=True)
        self.card(SX + 8, SY + 190, cw, 78, 'Weekly', '12 Mbps · 7 days', 'KES 800', cta='Buy with M-Pesa', vertical=True)
        self.card(SX + 16 + cw, SY + 190, cw, 78, 'Monthly', '20 Mbps · 30 days', 'KES 2500', badge='Best value', cta='Buy with M-Pesa', vertical=True)
        self.skeleton(SX + 8, SY + 282, SW - 16, 2)

    # minimal — one calm column
    def lay_minimal(self):
        self.header()
        self.add(text(SX + 8, SY + 40, 'Get online', 11, self.p['dark'], '700'))
        self.add(text(SX + 8, SY + 50, 'Choose a bundle and pay securely.', 6, self.p['muted']))
        for i, (name, meta, price) in enumerate([('1 Hour', '5 Mbps · Unlimited', 'KES 50'), ('Daily', '10 Mbps · 1 day', 'KES 200'), ('Weekly', '12 Mbps · 7 days', 'KES 800')]):
            self.card(SX + 8, SY + 60 + i * 36, SW - 16, 32, name, meta, price)
        self.field(SX + 8, SY + 176, SW - 16, 'Mobile number', '07…')
        self.cta(SX + 8, SY + 208, SW - 16)
        self.skeleton(SX + 8, SY + 244, SW - 16, 3)

    # night — dark venue
    def lay_night(self):
        p = self.p
        self.header(dark=True)
        self.chips(SX + 8, SY + 34, 3, 48, dark=True, labels=['Open now', 'M-Pesa', 'Guest Wi-Fi'])
        self.add(f'<rect x="{SX + 8}" y="{SY + 52}" width="{SW - 16}" height="46" rx="11" fill="{p["primary"]}" opacity=".92"/>')
        self.add(text(SX + 16, SY + 72, 'Fast Wi-Fi for guests', 8, '#ffffff', '700'))
        self.add(text(SX + 16, SY + 84, 'Online before the song ends', 6, 'rgba(255,255,255,.8)'))
        for i, (name, meta, price) in enumerate([('1 Hour', '5 Mbps · Unlimited', 'KES 50'), ('Daily', '10 Mbps · 1 day', 'KES 200')]):
            self.card(SX + 8, SY + 106 + i * 36, SW - 16, 32, name, meta, price, dark=True)
        y = SY + 186
        self.add(rect(SX + 8, y, SW - 16, 96, 11, '#16203c', f'stroke="{p["line"]}"'))
        self.field(SX + 16, y + 16, SW - 32, 'Mobile number', '07…')
        self.add(f'<rect x="{SX + 16}" y="{y + 44}" width="{SW - 32}" height="22" rx="7" fill="{p["accent"]}"/>')
        self.add(text(SX + SW / 2, y + 58, 'Pay with M-Pesa', 7.5, '#1a1a1a', '700', 'middle'))
        self.skeleton(SX + 16, y + 76, SW - 32, 1, dark=True)

    # corporate — plan table for estates and offices
    def lay_corporate(self):
        p = self.p
        self.header()
        self.chips(SX + 8, SY + 34, 3, 48, labels=['M-Pesa', '24/7', 'Instant'])
        self.add(rect(SX + 8, SY + 52, SW - 16, 40, 11, p['card'], f'stroke="{p["line"]}"'))
        self.add(text(SX + 16, SY + 68, 'Resident & guest access', 7.5, p['dark'], '700'))
        self.add(text(SX + 16, SY + 80, 'Select a plan, pay, and you are online.', 6, p['muted']))
        for i, (name, speed, valid, price) in enumerate([('1 Hour', '5 Mbps', '60 min', 'KES 50'), ('Daily', '10 Mbps', '1 day', 'KES 200'), ('Weekly', '12 Mbps', '7 days', 'KES 800')]):
            y = SY + 102 + i * 26
            self.add(f'<line x1="{SX + 8}" y1="{y + 24}" x2="{SX + SW - 8}" y2="{y + 24}" stroke="{p["line"]}"/>')
            self.add(text(SX + 12, y + 15, name, 7, p['ink'], '700'))
            self.add(text(SX + 60, y + 15, speed, 6, p['muted']))
            self.add(text(SX + 100, y + 15, valid, 6, p['muted']))
            self.add(text(SX + SW - 12, y + 15, price, 7.5, p['primary'], '800', 'end'))
        y = SY + 190
        self.add(rect(SX + 8, y, SW - 16, 60, 11, p['card'], f'stroke="{p["line"]}"'))
        self.add(text(SX + 16, y + 15, 'Checkout', 7.5, p['dark'], '700'))
        self.field(SX + 16, y + 26, SW - 32, 'Mobile number', '07…')
        self.cta(SX + 8, y + 72, SW - 16)
        self.skeleton(SX + 8, SY + 280, SW - 16, 2)

    # playful — salons and cafés
    def lay_playful(self):
        p = self.p
        self.header()
        self.chips(SX + 8, SY + 34, 3, 48, labels=['Hello!', 'M-Pesa', 'Vouchers'])
        self.add(rect(SX + 8, SY + 52, SW - 16, 30, 14, p['soft']))
        self.add(text(SX + SW / 2, SY + 71, 'Welcome to Kahawa WiFi', 7.5, p['dark'], '700', 'middle'))
        cw = (SW - 24) // 2
        self.card(SX + 8, SY + 90, cw, 66, '1 Hour', '5 Mbps', 'KES 50', cta='Buy', vertical=True)
        self.card(SX + 16 + cw, SY + 90, cw, 66, 'Daily', '10 Mbps', 'KES 200', cta='Buy', vertical=True)
        self.cta(SX + 8, SY + 166, SW - 16, 'Pay with M-Pesa')
        self.card(SX + 8, SY + 198, SW - 16, 32, 'Weekly', '12 Mbps · 7 days', 'KES 800')
        self.skeleton(SX + 8, SY + 240, SW - 16, 2)

    # advert — the offer leads
    def lay_advert(self):
        p = self.p
        self.header()
        self.gradient(SX + 8, SY + 34, SW - 16, 44, 12)
        self.add(text(SX + SW / 2, SY + 52, 'Special: 1 day bundle at KES 40', 6.5, '#ffffff', '700', 'middle'))
        self.add(text(SX + SW / 2, SY + 66, 'This week only · Kahawa, Nairobi', 5.5, 'rgba(255,255,255,.85)', '400', 'middle'))
        self.add(text(SX + 8, SY + 94, 'Wi-Fi bundles', 8.5, p['dark'], '700'))
        for i, (name, meta, price) in enumerate([('1 Hour', '5 Mbps · Unlimited', 'KES 50'), ('Daily', '10 Mbps · 1 day', 'KES 200'), ('Weekly', '12 Mbps · 7 days', 'KES 800')]):
            self.card(SX + 8, SY + 102 + i * 36, SW - 16, 32, name, meta, price)
        self.cta(SX + 8, SY + 220, SW - 16, 'Pay with M-Pesa')
        self.skeleton(SX + 8, SY + 254, SW - 16, 2)

    # voucher — counter sales first
    def lay_voucher(self):
        p = self.p
        self.header()
        self.gradient(SX + 8, SY + 34, SW - 16, 96, 13)
        self.pill(SX + 16, SY + 42, 40, 10, 'rgba(255,255,255,.2)')
        self.add(text(SX + 36, SY + 49, 'Scratch card', 5, '#ffffff', '700', 'middle'))
        self.add(text(SX + 16, SY + 70, 'Already have a code?', 8, '#ffffff', '700'))
        self.add(rect(SX + 16, SY + 78, SW - 32, 20, 5, 'rgba(255,255,255,.12)', 'stroke="rgba(255,255,255,.3)"'))
        self.add(text(SX + SW / 2, SY + 91, 'XXXX-XXXX-XXXX', 6.5, '#ffffff', '700', 'middle', extra='letter-spacing="1.4"'))
        self.add(f'<rect x="{SX + 16}" y="{SY + 104}" width="{SW - 32}" height="18" rx="6" fill="{p["accent"]}"/>')
        self.add(text(SX + SW / 2, SY + 116, 'Redeem voucher', 6.5, '#1a1a1a', '700', 'middle'))
        self.add(text(SX + 8, SY + 148, 'No card? Buy online', 8, p['dark'], '700'))
        for i, (name, meta, price) in enumerate([('1 Hour', '5 Mbps · Unlimited', 'KES 50'), ('Daily', '10 Mbps · 1 day', 'KES 200')]):
            self.card(SX + 8, SY + 156 + i * 36, SW - 16, 32, name, meta, price)
        self.cta(SX + 8, SY + 234, SW - 16, 'Pay with M-Pesa')
        self.skeleton(SX + 8, SY + 268, SW - 16, 2)

    # hotel — hospitality
    def lay_hotel(self):
        p = self.p
        self.header(serif=True)
        self.chips(SX + 8, SY + 34, 3, 48, labels=['Guest', 'M-Pesa', 'Concierge'])
        self.add(rect(SX + 8, SY + 52, SW - 16, 40, 8, p['soft'], f'stroke="{p["line"]}"'))
        self.add(text(SX + 16, SY + 68, 'CONCIERGE', 6.5, p['dark'], '400', 'start', 'Georgia, serif', 'letter-spacing="1.4"'))
        self.add(text(SX + 16, SY + 80, 'Need help? Call the front desk.', 5.8, p['muted'], '400', 'start', 'Georgia, serif'))
        self.add(text(SX + 8, SY + 106, 'Choose your stay online', 8.5, p['dark'], '400', 'start', 'Georgia, serif'))
        for i, (name, meta, price) in enumerate([('1 Hour', '5 Mbps · 60 min', 'KES 50'), ('Daily', '10 Mbps · 1 day', 'KES 200'), ('Weekly', '12 Mbps · 7 days', 'KES 800')]):
            y = SY + 114 + i * 34
            self.add(rect(SX + 8, y, SW - 16, 30, 4, p['card'], f'stroke="{p["line"]}"'))
            self.add(text(SX + 15, y + 14, name, 7, p['ink'], '400', 'start', 'Georgia, serif'))
            self.add(text(SX + 15, y + 23, meta, 5.5, p['muted'], '400', 'start', 'Georgia, serif'))
            self.add(text(SX + SW - 15, y + 19, price, 8, p['primary'], '400', 'end', 'Georgia, serif'))
        self.cta(SX + 8, SY + 222, SW - 16, 'Pay with M-Pesa')
        self.skeleton(SX + 8, SY + 256, SW - 16, 2)


def main() -> None:
    OUT.mkdir(parents=True, exist_ok=True)
    for layout in LAYOUTS:
        for skin in SKINS:
            path = OUT / f'{layout}-{skin}.svg'
            path.write_text(Poster(layout, skin).draw(), encoding='utf-8')
    print(f'wrote {len(LAYOUTS) * len(SKINS)} theme posters to {OUT.relative_to(pathlib.Path.cwd()) if pathlib.Path.cwd() in OUT.parents else OUT}')


if __name__ == '__main__':
    main()
