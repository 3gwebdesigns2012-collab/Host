/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 *
 * Self-hosted lightweight zero-dependency SVG chart kit (Histograms, Pie/Donut, Line/Area Graphs).
 */
(function () {
    'use strict';

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function fmt(n) {
        var num = Number(n) || 0;
        if (Math.abs(num) >= 1000000) return (num / 1000000).toFixed(1) + 'M';
        if (Math.abs(num) >= 1000) return (num / 1000).toFixed(1) + 'k';
        return String(Math.round(num * 100) / 100);
    }

    function renderHistogram(el, data) {
        var labels = data.labels || [];
        var values = (data.values || []).map(Number);
        var color = data.color || '#dc2626';
        var unit = data.unit ? ' ' + data.unit : '';
        if (!labels.length) {
            el.innerHTML = '<div class="text-xs text-slate-400 text-center py-8">No activity data yet.</div>';
            return;
        }
        var max = Math.max.apply(null, values.concat([1]));
        var w = 480, h = 190, padL = 34, padR = 10, padT = 18, padB = 28;
        var cw = w - padL - padR, ch = h - padT - padB;
        var step = cw / labels.length;
        var barW = Math.max(8, Math.min(34, step * 0.62));
        var parts = ['<svg viewBox="0 0 ' + w + ' ' + h + '" class="w-full h-44 overflow-visible" role="img" aria-label="Activity histogram">'];
        for (var g = 0; g <= 4; g++) {
            var gy = padT + (ch * g / 4);
            var gv = max * (1 - g / 4);
            parts.push('<line x1="' + padL + '" y1="' + gy + '" x2="' + (w - padR) + '" y2="' + gy + '" stroke="#e2e8f0" stroke-dasharray="3 3"/>');
            parts.push('<text x="' + (padL - 6) + '" y="' + (gy + 3) + '" text-anchor="end" font-size="9" fill="#64748b">' + esc(fmt(gv)) + '</text>');
        }
        labels.forEach(function (lbl, i) {
            var v = values[i] || 0;
            var bh = Math.max(v > 0 ? 4 : 1, (v / max) * ch);
            var bx = padL + i * step + (step - barW) / 2;
            var by = padT + ch - bh;
            parts.push('<g><rect x="' + bx.toFixed(1) + '" y="' + by.toFixed(1) + '" width="' + barW.toFixed(1) + '" height="' + bh.toFixed(1) + '" rx="4" fill="' + esc(color) + '" opacity="' + (v > 0 ? '0.9' : '0.22') + '"><title>' + esc(lbl + ': ' + v.toLocaleString() + unit) + '</title></rect>');
            if (labels.length <= 14 && (labels.length <= 8 || i % 2 === 0 || i === labels.length - 1)) {
                parts.push('<text x="' + (bx + barW / 2).toFixed(1) + '" y="' + (h - 8) + '" text-anchor="middle" font-size="8.5" fill="#64748b">' + esc(lbl) + '</text>');
            }
            if (v > 0 && labels.length <= 8) {
                parts.push('<text x="' + (bx + barW / 2).toFixed(1) + '" y="' + (by - 4).toFixed(1) + '" text-anchor="middle" font-size="8.5" font-weight="700" fill="#0f172a">' + esc(fmt(v)) + '</text>');
            }
            parts.push('</g>');
        });
        parts.push('</svg>');
        el.innerHTML = parts.join('');
    }

    function renderPie(el, items) {
        var list = Array.isArray(items) ? items : [];
        var total = list.reduce(function (acc, it) { return acc + (Number(it.value) || 0); }, 0);
        if (!list.length || total <= 0) {
            el.innerHTML = '<div class="text-xs text-slate-400 text-center py-8">No breakdown data yet.</div>';
            return;
        }
        var r = 60, cx = 75, cy = 75, circ = 2 * Math.PI * r, offset = 0;
        var svg = ['<svg viewBox="0 0 150 150" class="w-36 h-36 shrink-0" role="img" aria-label="Distribution chart">'];
        svg.push('<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="#f1f5f9" stroke-width="24"/>');
        var legend = ['<div class="flex-1 min-w-0 space-y-1.5 text-[11px]">'];
        list.forEach(function (it) {
            var v = Number(it.value) || 0;
            if (v <= 0) return;
            var pct = (v / total) * 100;
            var dash = (v / total) * circ;
            svg.push('<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="' + esc(it.color || '#0b1325') + '" stroke-width="24" stroke-dasharray="' + dash.toFixed(2) + ' ' + circ.toFixed(2) + '" stroke-dashoffset="' + (-offset).toFixed(2) + '" transform="rotate(-90 ' + cx + ' ' + cy + ')"><title>' + esc(it.label + ': ' + v.toLocaleString() + ' (' + pct.toFixed(1) + '%)') + '</title></circle>');
            offset += dash;
            legend.push('<div class="flex items-center justify-between gap-2"><span class="inline-flex items-center gap-1.5 truncate"><span class="w-2.5 h-2.5 rounded-full shrink-0" style="background:' + esc(it.color || '#0b1325') + '"></span><span class="truncate text-slate-700 font-semibold">' + esc(it.label) + '</span></span><span class="font-black text-slate-900 shrink-0">' + esc(fmt(v)) + ' <span class="text-slate-400 font-medium">(' + pct.toFixed(0) + '%)</span></span></div>');
        });
        svg.push('<text x="' + cx + '" y="' + (cy - 2) + '" text-anchor="middle" font-size="14" font-weight="800" fill="#0f172a">' + esc(fmt(total)) + '</text>');
        svg.push('<text x="' + cx + '" y="' + (cy + 12) + '" text-anchor="middle" font-size="8" font-weight="700" fill="#64748b">TOTAL</text>');
        svg.push('</svg>');
        legend.push('</div>');
        el.innerHTML = '<div class="flex items-center gap-4">' + svg.join('') + legend.join('') + '</div>';
    }

    function renderLine(el, data) {
        var labels = data.labels || [];
        var values = (data.values || []).map(Number);
        var color = data.color || '#15803d';
        var prefix = data.prefix || '';
        if (!labels.length) {
            el.innerHTML = '<div class="text-xs text-slate-400 text-center py-8">No trend data yet.</div>';
            return;
        }
        var max = Math.max.apply(null, values.concat([1]));
        var w = 480, h = 190, padL = 42, padR = 14, padT = 18, padB = 28;
        var cw = w - padL - padR, ch = h - padT - padB;
        var pts = labels.map(function (lbl, i) {
            var x = labels.length === 1 ? padL + cw / 2 : padL + (i / (labels.length - 1)) * cw;
            var y = padT + ch - ((values[i] || 0) / max) * ch;
            return { x: x, y: y, v: values[i] || 0, l: lbl };
        });
        var gid = 'kadg_' + Math.random().toString(36).slice(2, 8);
        var poly = pts.map(function (p) { return p.x.toFixed(1) + ',' + p.y.toFixed(1); }).join(' ');
        var area = padL + ',' + (padT + ch) + ' ' + poly + ' ' + (pts[pts.length - 1].x.toFixed(1)) + ',' + (padT + ch);
        var out = ['<svg viewBox="0 0 ' + w + ' ' + h + '" class="w-full h-44 overflow-visible" role="img" aria-label="Trend line graph">'];
        out.push('<defs><linearGradient id="' + gid + '" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="' + esc(color) + '" stop-opacity="0.28"/><stop offset="100%" stop-color="' + esc(color) + '" stop-opacity="0.02"/></linearGradient></defs>');
        for (var g = 0; g <= 4; g++) {
            var gy = padT + (ch * g / 4);
            var gv = max * (1 - g / 4);
            out.push('<line x1="' + padL + '" y1="' + gy + '" x2="' + (w - padR) + '" y2="' + gy + '" stroke="#e2e8f0" stroke-dasharray="3 3"/>');
            out.push('<text x="' + (padL - 6) + '" y="' + (gy + 3) + '" text-anchor="end" font-size="9" fill="#64748b">' + esc(fmt(gv)) + '</text>');
        }
        out.push('<polygon points="' + area + '" fill="url(#' + gid + ')"/>');
        out.push('<polyline fill="none" stroke="' + esc(color) + '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" points="' + poly + '"/>');
        pts.forEach(function (p) {
            out.push('<circle cx="' + p.x.toFixed(1) + '" cy="' + p.y.toFixed(1) + '" r="3.6" fill="#ffffff" stroke="' + esc(color) + '" stroke-width="2.2"><title>' + esc(p.l + ': ' + prefix + p.v.toLocaleString()) + '</title></circle>');
            out.push('<text x="' + p.x.toFixed(1) + '" y="' + (h - 8) + '" text-anchor="middle" font-size="8.5" fill="#64748b">' + esc(p.l) + '</text>');
        });
        out.push('</svg>');
        el.innerHTML = out.join('');
    }

    function boot() {
        document.querySelectorAll('[data-kad-chart]').forEach(function (el) {
            if (el.dataset.kadRendered === '1') return;
            var type = el.dataset.kadChart;
            var raw = el.getAttribute('data-payload') || '{}';
            try {
                var parsed = JSON.parse(raw);
                if (type === 'histogram') renderHistogram(el, parsed);
                else if (type === 'pie') renderPie(el, parsed);
                else if (type === 'line') renderLine(el, parsed);
                el.dataset.kadRendered = '1';
            } catch (e) {
                el.innerHTML = '<div class="text-xs text-slate-400 py-4">Chart unavailable.</div>';
            }
        });
    }

    window.KadCharts = { render: boot, histogram: renderHistogram, pie: renderPie, line: renderLine };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
