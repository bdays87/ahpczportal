{{-- One Export button for every page: all records of this page's lists, and any table on screen. --}}
@auth
@php $lists = \App\Support\Export\Datasets::visible(request()->route()?->getName()); @endphp
<div id="export-menu" data-url="{{ route('export.table') }}" data-lists='@json(collect($lists)->map(fn ($d, $k) => ['title' => $d['title'], 'url' => url('/export/data/'.$k)])->values())'
     style="position:fixed;right:18px;bottom:18px;z-index:900;display:none">
    <div data-panel style="display:none;position:absolute;right:0;bottom:46px;width:310px;max-height:60vh;overflow:auto;background:#fff;color:#111;border:1px solid #d1d5db;border-radius:8px;box-shadow:0 10px 30px rgba(0,0,0,.2);padding:10px;font-size:13px"></div>
    <button type="button" data-toggle style="background:#111827;color:#fff;border-radius:999px;padding:9px 18px;font-size:13px;font-weight:600;box-shadow:0 4px 12px rgba(0,0,0,.25);cursor:pointer">⬇ Export</button>
</div>
<script>
(function () {
    const tables = () => [...document.querySelectorAll('table')].filter(t => t.offsetParent !== null && t.querySelector('thead th'));
    const refresh = () => {
        const box = document.getElementById('export-menu');
        if (box) box.style.display = (tables().length || JSON.parse(box.dataset.lists).length) ? 'block' : 'none';
    };
    const clean = el => {
        const copy = el.cloneNode(true);
        copy.querySelectorAll('button, script, style, template, svg').forEach(n => n.remove());
        el.querySelectorAll('input, select, textarea').forEach((input, i) => {
            const target = copy.querySelectorAll('input, select, textarea')[i];
            if (!target) return;
            const value = input.type === 'checkbox' ? (input.checked ? 'Yes' : 'No')
                : input.tagName === 'SELECT' ? (input.selectedOptions[0]?.text || '') : input.value;
            target.replaceWith(document.createTextNode(value));
        });
        return copy.textContent.replace(/\s+/g, ' ').trim();
    };
    const read = (table, title) => {
        const headings = [...table.querySelectorAll('thead tr:last-child th')].map(clean);
        const rows = [...table.querySelectorAll('tbody tr')]
            .filter(r => r.closest('table') === table && r.cells.length > 1)
            .map(r => [...r.cells].map(clean));
        // Drop columns that hold only buttons
        const keep = headings.map((h, i) => h !== '' || rows.some(r => r[i]));
        const pick = row => row.filter((v, i) => keep[i] !== false);
        return { title, headings: pick(headings), rows: rows.map(pick) };
    };
    const send = (format, payload) => {
        const box = document.getElementById('export-menu');
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = box.dataset.url;
        const add = (name, value) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = name; i.value = value; form.appendChild(i); };
        add('_token', document.querySelector('meta[name="csrf-token"]').content);
        add('format', format);
        add('payload', JSON.stringify(payload));
        document.body.appendChild(form);
        form.submit();
        form.remove();
    };
    const line = (panel, title, make) => {
        const row = document.createElement('div');
        row.style.cssText = 'padding:6px 0;border-bottom:1px solid #f3f4f6';
        const name = document.createElement('div');
        name.textContent = title;
        name.style.cssText = 'font-weight:600;margin-bottom:4px';
        row.appendChild(name);
        ['pdf', 'xlsx', 'csv', 'txt'].forEach(f => {
            const b = make(f);
            b.textContent = f.toUpperCase();
            b.style.cssText = 'display:inline-block;border:1px solid #d1d5db;border-radius:5px;padding:3px 10px;margin-right:5px;cursor:pointer;font-size:12px';
            row.appendChild(b);
        });
        panel.appendChild(row);
    };
    const heading = (panel, text) => {
        const h = document.createElement('div');
        h.textContent = text;
        h.style.cssText = 'font-size:11px;text-transform:uppercase;color:#6b7280;margin-top:4px';
        panel.appendChild(h);
    };
    const open = () => {
        const box = document.getElementById('export-menu');
        const panel = box.querySelector('[data-panel]');
        if (panel.style.display === 'block') { panel.style.display = 'none'; return; }
        panel.innerHTML = '';
        const lists = JSON.parse(box.dataset.lists);
        if (lists.length) heading(panel, 'All records');
        lists.forEach(l => line(panel, l.title, f => { const a = document.createElement('a'); a.href = l.url + '/' + f; return a; }));
        const shown = tables();
        if (shown.length) heading(panel, 'What is on screen');
        shown.forEach((t, i) => {
            const near = t.closest('.card, [class*="card"], dialog')?.querySelector('.card-title, h1, h2, h3, [class*="text-xl"], [class*="text-2xl"]');
            const title = (near && clean(near)) || document.title.split(' - ')[0] || ('Table ' + (i + 1));
            line(panel, shown.length > 1 ? title + ' (table ' + (i + 1) + ')' : title, f => {
                const b = document.createElement('button');
                b.type = 'button';
                b.addEventListener('click', () => send(f, read(t, title)));
                return b;
            });
        });
        panel.style.display = 'block';
    };
    if (!window.__exportHooked) {
        window.__exportHooked = true;
        document.addEventListener('click', e => {
            if (e.target.closest('#export-menu [data-toggle]')) return open();
            const panel = document.querySelector('#export-menu [data-panel]');
            if (panel && !e.target.closest('#export-menu')) panel.style.display = 'none';
            setTimeout(refresh, 600);
        });
        document.addEventListener('livewire:navigated', refresh);
        // Tables that appear after a search or a tab change
        setInterval(refresh, 1500);
    }
    setTimeout(refresh, 100);
})();
</script>
@endauth
