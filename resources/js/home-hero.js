// The map at the top of the home page: a chart of the Philippines that frames itself around the ports in use.
// It mirrors the ticket next to it (Alpine component heroTicket in home/hero.blade.php) and never replaces it: the choices
// live there, the map calls its tap() and is told about changes with a "hero:change" event on the section.
// app.js loads this file only on a page that has the map, or the other hero, the living sea.
//
// Map units: x = (lon - 116) * 976, y = (21.5 - lat) * 1000. `zoom` is pixels per map unit.

const seaModule = Object.values(import.meta.glob('./sea.js'))[0];
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;

const at = (lon, lat) => [(lon - 116) * 976, (21.5 - lat) * 1000];

// The three parts of the country, always named while the whole of it is in view: in the first of these places that is
// free, else out on the sea that is its own, in these directions (never beside another part: that would be a wrong name)
const REGIONS = [
    ['Luzon', [[121.1, 16.9], [121.3, 17.6], [120.9, 15.6], [122.9, 16.6]], [[1, 0], [-1, 0]]],
    ['Visayas', [[123.65, 11.6], [122.95, 11.05], [124.3, 10.6], [121.2, 10.9], [126.6, 11.3], [126.9, 10.6]], [[1, 0]]],
    ['Mindanao', [[125, 7.85], [124.8, 7.4], [125.3, 8.3], [127, 7.6]], [[1, 0], [0, 1]]],
];
// [name, longitude, latitude, zoom it appears at, zoom it goes at, water?]
const NAMES = [
    ['Philippine Sea', 125.6, 15.2, 0, 0.12, 1], ['West Philippine Sea', 117.9, 14.6, 0, 0.12, 1], ['Sulu Sea', 120.1, 8.4, 0, 0.2, 1], ['Celebes Sea', 123.2, 4.9, 0, 0.3, 1],
    ['Palawan', 118.55, 9.75, 0, 0.3], ['Palawan', 118.1, 10.5, 0, 0.05], ['Samar', 125.05, 11.95, 0.05, 0.4], ['Leyte', 124.85, 10.85, 0.06, 0.4],
    ['Panay', 122.5, 11.15, 0.05, 0.4], ['Negros', 122.95, 9.95, 0.05, 0.4], ['Cebu', 123.72, 10.45, 0.07, 0.6], ['Bohol', 124.2, 9.85, 0.06, 0.6], ['Mindoro', 121.1, 12.95, 0.05, 0.4],
    ['Masbate', 123.55, 12.2, 0.06, 0.6], ['Catanduanes', 124.24, 13.8, 0.12, 0.7], ['Marinduque', 121.97, 13.38, 0.15, 0.9], ['Siargao', 126.06, 9.88, 0.09, 0.9], ['Siquijor', 123.57, 9.19, 0.2, 1.2],
    ['Camiguin', 124.72, 9.17, 0.2, 1.5], ['Guimaras', 122.62, 10.58, 0.15, 1], ['Bicol', 123.4, 13.5, 0.06, 0.3], ['Zamboanga Peninsula', 122.75, 7.95, 0.1, 0.5],
    ['Bohol Sea', 124.3, 9.1, 0.09, 0.6, 1], ['Visayan Sea', 123.65, 11.55, 0.09, 0.6, 1], ['Sibuyan Sea', 122.55, 12.85, 0.09, 0.6, 1], ['Moro Gulf', 122.95, 6.75, 0.07, 0.9, 1], ['Davao Gulf', 125.72, 6.6, 0.1, 0.8, 1],
    ['Sulu Sea', 121.1, 6.6, 0.2, 1.5, 1], ['Celebes Sea', 122.25, 6.2, 0.2, 1.2, 1], ['Basilan Strait', 122.27, 6.81, 0.6, 3, 1], ['Basilan', 122.02, 6.6, 0.2, 3], ['Jolo Island', 121.13, 5.98, 0.2, 3], ['Tawi-Tawi', 119.98, 5.18, 0.15, 1.5],
];
// The peaks sailors know the islands by: [name, longitude, latitude, metres]
const PEAKS = [
    ['Mt Pulag', 120.898, 16.598, 2928], ['Mt Pinatubo', 120.35, 15.13, 1486], ['Mt Banahaw', 121.49, 14.07, 2170], ['Mayon', 123.685, 13.257, 2463], ['Mt Halcon', 120.99, 13.26, 2586],
    ['Mt Guiting-Guiting', 122.57, 12.41, 2058], ['Mt Mantalingajan', 117.67, 8.81, 2086], ['Kanlaon', 123.13, 10.41, 2465], ['Mt Hibok-Hibok', 124.67, 9.2, 1332], ['Mt Kitanglad', 124.92, 8.13, 2899],
    ['Mt Apo', 125.27, 6.99, 2954], ['Basilan Peak', 122.07, 6.55, 971],
];

const clamp = (value, low, high) => Math.max(low, Math.min(high, value));
const overlaps = (a, b) => a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;
const el = (tag, className, parent) => {
    const node = document.createElement(tag);
    node.className = className;
    parent?.append(node);
    return node;
};

async function chart(map) {
    const section = map.closest('[data-hero]');
    const { ports: given, legs } = JSON.parse(document.getElementById('hero-data').textContent);
    const land = await fetch(map.dataset.routeMap).then((response) => response.json());
    const ticket = () => window.Alpine.$data(section);

    /* ---------- What is on the map ---------- */

    const rings = land.rings.map((steps) => {
        const points = [];
        let [x, y] = [0, 0];
        for (let i = 0; i < steps.length; i += 2) points.push([(x += steps[i]) * 0.976, (y += steps[i + 1])]);
        // Rounded through the middle of each side: the outline has too few points to show its corners up close
        const middle = (i) => [(points[i][0] + points[(i + 1) % points.length][0]) / 2, (points[i][1] + points[(i + 1) % points.length][1]) / 2].map((n) => n.toFixed(1)).join(' ');
        const d = `M${middle(points.length - 1)}` + points.map(([px, py], i) => `Q${px.toFixed(1)} ${py} ${middle(i)}`).join('') + 'Z';
        const [xs, ys] = [points.map((p) => p[0]), points.map((p) => p[1])];
        return { points, d, path: new Path2D(d), left: Math.min(...xs), right: Math.max(...xs), top: Math.min(...ys), bottom: Math.max(...ys) };
    });
    const onLand = (x, y) => rings.some(({ points, left, right, top, bottom }) => {
        if (x < left || x > right || y < top || y > bottom) return false;
        let inside = false;
        for (let i = 0, j = points.length - 1; i < points.length; j = i++) {
            const [[ax, ay], [bx, by]] = [points[i], points[j]];
            if (ay > y !== by > y && x < ((bx - ax) * (y - ay)) / (by - ay) + ax) inside = ! inside;
        }
        return inside;
    });

    const ports = new Map();
    for (const { name, city, lat, lon } of given) {
        if (lat === null) continue;   // nobody knows where it is: it stays on the ticket only
        let [x, y] = at(lon, lat);
        // Two ports in one town would hide each other for good: stand them a little apart
        for (let turn = 0; [...ports.values()].some((port) => Math.hypot(port.x - x, port.y - y) < 9); turn += 2.4) [x, y] = [at(lon, lat)[0] + 12 * Math.cos(turn) * (1 + turn / 6), at(lon, lat)[1] + 12 * Math.sin(turn) * (1 + turn / 6)];
        ports.set(name, { name, city, x, y, ties: 0 });
    }

    // One line per pair of ports, whichever way it sails
    const lines = new Map();
    const key = (a, b) => (a < b ? `${a}|${b}` : `${b}|${a}`);
    for (const from in legs) {
        for (const to in legs[from]) {
            if (! ports.has(from) || ! ports.has(to)) continue;
            ports.get(from).ties++;
            ports.get(to).ties++;
            const id = key(from, to);
            if (! lines.has(id)) lines.set(id, { a: ports.get(from < to ? from : to), b: ports.get(from < to ? to : from) });
        }
    }
    const few = lines.size <= 12;

    // A gentle curve, bent to the side where it crosses the least land
    const bend = (line) => {
        if (line.mid) return line.mid;
        const { a, b } = line;
        let best = Infinity;
        for (const curve of [0.07, -0.07, 0.18, -0.18, 0.32, -0.32]) {
            const mid = [(a.x + b.x) / 2 - (b.y - a.y) * curve, (a.y + b.y) / 2 + (b.x - a.x) * curve];
            let dry = Math.abs(curve) * 3;
            for (let i = 2; i < 23; i++) {
                const t = i / 24;
                if (onLand((1 - t) ** 2 * a.x + 2 * t * (1 - t) * mid[0] + t * t * b.x, (1 - t) ** 2 * a.y + 2 * t * (1 - t) * mid[1] + t * t * b.y)) dry++;
            }
            if (dry < best) [best, line.mid] = [dry, mid];
        }
        return line.mid;
    };

    /* ---------- Its layers ---------- */

    const waterCanvas = el('canvas', 'map-layer map-water', map);
    const canvas = el('canvas', 'map-layer', map);
    const pen = canvas.getContext('2d');
    const layer = el('div', 'map-layer', map);
    const tip = el('p', 'map-note', map);
    const tools = el('div', 'map-tools', map);
    const tool = (label, path, press) => {
        const button = el('button', 'map-tool', tools);
        button.type = 'button';
        button.tabIndex = -1;
        button.title = label;
        button.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" width="22" height="22"><path d="${path}"/></svg>`;
        button.addEventListener('click', press);
        return button;
    };

    let [W, H] = [0, 0];
    let view = null;                       // { x, y, zoom }: the map unit in the middle of the box
    let scene = { items: [], words: [] };  // what layout() decided to show
    let hover = null;
    let drawn = 1;                         // how much of the chosen route is on the paper
    let water = null;
    let picked = { from: '', to: '', snag: null };

    const sx = (x, v = view) => (x - v.x) * v.zoom + W / 2;
    const sy = (y, v = view) => (y - v.y) * v.zoom + H / 2;

    /* ---------- Framing ---------- */

    const boxOf = (node) => {
        const [outer, inner] = [map.getBoundingClientRect(), node.getBoundingClientRect()];
        return { x: inner.left - outer.left, y: inner.top - outer.top, w: inner.width, h: inner.height };
    };
    const title = section.querySelector('[data-hero-title]');
    const form = section.querySelector('[data-hero-ticket]');
    const small = () => W < 640;

    // The view that shows all these ports clear of the headline, the ticket and the buttons
    const fit = (names, closest = 0.62, spare = 0) => {
        const shown = [...names].map((name) => ports.get(name)).filter(Boolean);
        if (! shown.length) return { x: at(122.3, 0)[0], y: at(0, 12)[1], zoom: H / 17500 };
        const [xs, ys] = [shown.map((p) => p.x), shown.map((p) => p.y)];
        const [left, right, top, bottom] = [Math.min(...xs), Math.max(...xs), Math.min(...ys), Math.max(...ys)];
        const [head, foot] = [boxOf(title), boxOf(form)];
        const floor = Math.min(H, foot.y) - 14 - spare;
        const side = small() ? 56 : 104;
        const tall = 38;
        // Below the headline, or, when there is room, beside it: whichever shows the ports larger
        const rooms = [{ x: side, y: head.y + head.h + tall, r: W - side, b: floor - tall }];
        if (! small()) rooms.push({ x: head.x + head.w + 90, y: 24 + tall, r: W - side - 50, b: floor - tall });
        const best = rooms.map((room) => ({ ...room, zoom: Math.min(Math.max(20, room.r - room.x) / (right - left || 1), Math.max(20, room.b - room.y) / (bottom - top || 1), closest) }))
            .reduce((a, b) => (b.zoom > a.zoom ? b : a));
        return { zoom: best.zoom, x: (left + right) / 2 - ((best.x + best.r) / 2 - W / 2) / best.zoom, y: (top + bottom) / 2 - ((best.y + best.b) / 2 - H / 2) / best.zoom };
    };
    const reach = (from) => Object.keys(legs[from] ?? {});
    const home = () => fit([...ports.values()].some((port) => port.ties) ? [...ports.values()].filter((port) => port.ties).map((port) => port.name) : ports.keys());
    const wanted = () => (picked.from && picked.to ? fit([picked.from, picked.to], 0.62, small() ? 66 : 0) : // room for the note under the route
         picked.from && ! few ? fit([picked.from, ...reach(picked.from)]) : home());

    /* ---------- What fits: groups, names, words ---------- */

    const font = () => `700 ${small() ? 14 : 16}px Inter, sans-serif`;
    const measure = (text, face) => {
        pen.font = face;
        return pen.measureText(text).width;
    };

    const layout = (v) => {
        const { from, to } = picked;
        const chosen = (port) => port.name === from || port.name === to;
        const open = (port) => (from && ! to ? port.name in (legs[from] ?? {}) : port.ties > 0);
        const rank = (port) => (chosen(port) ? 1e6 : 0) + (open(port) ? 1e4 : 0) + port.ties;

        const near = matchMedia('(pointer: coarse)').matches ? 34 : 26;
        const items = [];
        for (const port of [...ports.values()].sort((a, b) => rank(b) - rank(a))) {
            const [x, y] = [sx(port.x, v), sy(port.y, v)];
            if (x < -60 || y < -60 || x > W + 60 || y > H + 60) continue;
            const host = ! chosen(port) && items.find((item) => ! item.chosen && item.open === open(port) && Math.hypot(item.x - x, item.y - y) < near);
            if (host) host.ports.push(port);
            else items.push({ x, y, ports: [port], chosen: chosen(port), open: open(port) });
        }
        // A group stands in the middle of its ports; one that then touches a neighbour takes it in
        const centre = (item) => {
            if (item.ports.length === 1) return;
            item.wx = item.ports.reduce((sum, port) => sum + port.x, 0) / item.ports.length;
            item.wy = item.ports.reduce((sum, port) => sum + port.y, 0) / item.ports.length;
            [item.x, item.y] = [sx(item.wx, v), sy(item.wy, v)];
        };
        const radius = (item) => (item.ports.length > 1 ? 17 : 9);
        items.forEach(centre);
        for (let i = 0; i < items.length; i++) {
            const item = items[i];
            const other = item.chosen ? -1 : items.findIndex((next, j) => j > i && ! next.chosen && next.open === item.open && Math.hypot(next.x - item.x, next.y - item.y) < radius(item) + radius(next) + 4);
            if (other < 0) continue;
            item.ports.push(...items.splice(other, 1)[0].ports);
            centre(item);
            i = -1; // it moved: look again from the start
        }

        // First, because the names keep clear of the buttons that are there
        const start = home();
        reset.hidden = Math.abs(start.zoom / v.zoom - 1) < 0.02 && Math.hypot(start.x - v.x, start.y - v.y) * v.zoom < 12;
        const taken = [title, form, tools].map(boxOf).map(({ x, y, w, h }) => ({ x: x - 8, y: y - 8, w: w + 16, h: h + 16 }));
        for (const item of items) {
            const r = radius(item);
            item.dot = { x: item.x - r, y: item.y - r, w: 2 * r, h: 2 * r };
        }
        const dots = items.map((item) => item.dot);
        const free = (box, own, over = false) => box.x > 6 && box.y > 6 && box.x + box.w < W - 6 && box.y + box.h < H - 6
            && ! taken.some((other) => overlaps(box, other)) && (over || ! dots.some((other) => other !== own && overlaps(box, other)));

        // Names in order of weight, each on the first side that is free, away from the chosen route when that is possible
        const track = [];
        const line = lines.get(key(from, to));
        if (line) {
            const mid = bend(line);
            for (let t = 0.12; t < 0.9; t += 0.06) {
                const [x, y] = [(1 - t) ** 2 * line.a.x + 2 * t * (1 - t) * mid[0] + t * t * line.b.x, (1 - t) ** 2 * line.a.y + 2 * t * (1 - t) * mid[1] + t * t * line.b.y];
                track.push({ x: sx(x, v) - 4, y: sy(y, v) - 4, w: 8, h: 8, wx: x, wy: y });
            }
        }
        const high = small() ? 30 : 34;
        const name = (item) => {
            const [port] = item.ports;
            const wide = Math.ceil(measure(port.city, font())) + (small() ? 20 : 26);
            const [x, y, gap] = [item.x, item.y, 13];
            const sides = { right: [x + gap, y - high / 2], left: [x - gap - wide, y - high / 2], top: [x - wide / 2, y - gap - high], bottom: [x - wide / 2, y + gap],
                'top-right': [x - 14, y - gap - high], 'bottom-right': [x - 14, y + gap], 'top-left': [x - wide + 14, y - gap - high], 'bottom-left': [x - wide + 14, y + gap] };
            // Clear of the route, then on it, and a chosen port is named even on top of another dot
            for (const [strict, over] of [[true, false], [false, false], ...(item.chosen ? [[false, true]] : [])]) {
                for (const [side, [bx, by]] of Object.entries(sides)) {
                    const box = { x: bx, y: by, w: wide, h: high + 4 };
                    if (! free(box, item.dot, over) || (strict && track.some((point) => overlaps(box, point)))) continue;
                    item.label = { dx: bx - x, dy: by - y };
                    taken.push(box);
                    return;
                }
            }
        };
        items.filter((item) => item.chosen).forEach(name);

        // What the map has to say about the choice sits on its route, or next to the port that cannot be reached
        let note = null;
        const said = line ? ticket().crossing() : null;
        const snag = picked.snag && ports.get(picked.snag.port);
        if (said || snag) {
            say(said ? { lines: said } : { lines: [picked.snag.text], via: picked.snag.via });
            const [w, h] = [tip.offsetWidth, tip.offsetHeight];
            const spots = snag ? [[sx(snag.x, v), sy(snag.y, v)]] : track.map((point) => [point.x + 4, point.y + 4]).sort((a, b) => Math.abs(a[0] - track[7].x) + Math.abs(a[1] - track[7].y) - Math.abs(b[0] - track[7].x) - Math.abs(b[1] - track[7].y));
            for (const away of [18, 40, 70, 110]) {
                for (const [x, y] of spots) {
                    for (const [bx, by] of [[x + away, y - h / 2], [x - away - w, y - h / 2], [x - w / 2, y + away], [x - w / 2, y - away - h]]) {
                        const box = { x: bx, y: by, w, h: h + 4 };
                        if (! note && free(box) && ! track.some((point) => overlaps(box, point))) note = box;
                    }
                }
            }
            note ??= { x: W / 2 - w / 2, y: Math.min(H, boxOf(form).y) - h - 16, w, h };
            taken.push(note);
        }

        const words = [];
        const face = (sea) => `${sea ? 'italic 400' : '600'} ${small() ? 12 : 14}px Inter, sans-serif`;
        const write = (text, x, y, sea, dy = 0) => {
            const wide = measure(text, face(sea));
            const box = { x: sx(x, v) - wide / 2 - 4, y: sy(y, v) - 9 + dy, w: wide + 8, h: 18 };
            if (words.some((word) => word.text === text) || ! free(box)) return false;
            taken.push(box);
            return words.push({ text, x, y, sea, dy, face: face(sea) });
        };
        if (v.zoom < 0.16) {
            for (const [text, places, ways] of REGIONS) {
                const spots = places.map((place) => at(...place));
                const [[x0, y0]] = spots;
                for (let away = 30; away < W; away += 12) for (const [right, down] of ways) spots.push([x0 + (right * away) / v.zoom, y0 + (down * away) / v.zoom]);
                const half = measure(text, face(false)) / 2 / v.zoom;
                const clear = ([x, y]) => new Set([-1, -0.5, 0, 0.5, 1].map((part) => onLand(x + part * half, y))).size === 1; // not across a coast
                spots.some((spot) => clear(spot) && write(text, ...spot, false)) || spots.some((spot) => write(text, ...spot, false));
            }
        }
        items.filter((item) => ! item.chosen && item.ports.length === 1 && (item.open || few)).forEach(name);
        for (const [text, lon, lat, low, high, sea] of NAMES) if (v.zoom >= low && v.zoom < high) write(text, ...at(lon, lat), sea);
        if (v.zoom > 0.22) for (const [text, lon, lat, metres] of PEAKS) write(`${text}, ${metres.toLocaleString('en')} m`, ...at(lon, lat), false, 17);

        return { items, words, note: note && { wx: v.x + (note.x - W / 2) / v.zoom, wy: v.y + (note.y - H / 2) / v.zoom } };
    };

    /* ---------- Putting it on screen ---------- */

    const say = ({ lines: text, via }) => {
        tip.hidden = false; // a hidden box has no size, and layout() measures it
        tip.replaceChildren(...text.map((part) => Object.assign(document.createElement('span'), { textContent: part })));
        if (via) {
            const button = el('button', 'map-via', tip);
            button.type = 'button';
            button.tabIndex = -1;
            button.textContent = `Go through ${ports.get(via)?.city ?? via}`;
            button.addEventListener('click', () => ticket().tap(via));
        }
    };

    const pool = new Map();
    const show = (next) => {
        scene = next;
        const kept = new Set();
        for (const item of scene.items) {
            const [first] = item.ports;
            const group = item.ports.length > 1;
            const id = item.ports.map((port) => port.name).sort().join('|');
            kept.add(id);
            if (! pool.has(id)) {
                const button = el('button', 'map-port', layer);
                button.type = 'button';
                button.tabIndex = -1;
                el('i', '', button);
                el('span', '', button);
                pool.set(id, button);
            }
            const button = (item.button = pool.get(id));
            const [dot, label] = button.children;
            button.dataset.state = item.chosen ? 'picked' : item.open ? 'open' : 'quiet';
            button.toggleAttribute('data-group', group);
            dot.textContent = group ? item.ports.length : '';
            label.textContent = first.city;
            label.hidden = ! item.label;
            if (item.label) label.style.transform = `translate(${item.label.dx}px, ${item.label.dy}px)`;
            button.onclick = () => (group ? glide(closer(item.ports)) : ticket().tap(first.name));
            button.onpointerenter = (event) => event.pointerType === 'mouse' && peek(item);
            button.onpointerleave = () => peek(null);
        }
        for (const [id, button] of pool) {
            if (kept.has(id)) continue;
            button.remove();
            pool.delete(id);
        }
        if (hover && ! scene.items.includes(hover)) hover = null;
        tip.hidden = ! scene.note;
        place();
    };

    // Zooming in on a group always takes it apart
    const closer = (group) => {
        const next = fit(group.map((port) => port.name), 3);
        return next.zoom > view.zoom * 1.6 ? next : { ...next, zoom: Math.min(4, view.zoom * 2.2), x: group[0].x, y: group[0].y };
    };

    // The port under the pointer says its name and its next ferry
    const peek = (item) => {
        hover = item;
        if (! scene.note) {
            tip.hidden = ! item;
            if (item) {
                const [first] = item.ports;
                say({ lines: item.ports.length > 1 ? [`${item.ports.length} ports`, 'Tap to look closer'] : ticket().about(first.name, ! item.label) });
                const [w, h] = [tip.offsetWidth, tip.offsetHeight];
                const above = item.y - 58 - h;
                tip.style.transform = `translate(${clamp(item.x - w / 2, 8, W - w - 8)}px, ${above > 8 ? above : item.y + 52}px)`;
            }
        }
        draw();
    };

    const place = () => {
        for (const item of scene.items) {
            const [port] = item.ports;
            [item.x, item.y] = [sx(item.wx ?? port.x), sy(item.wy ?? port.y)];
            item.button.style.transform = `translate(${item.x}px, ${item.y}px)`;
        }
        if (scene.note) tip.style.transform = `translate(${sx(scene.note.wx)}px, ${sy(scene.note.wy)}px)`;
        water?.frame(view.x - W / 2 / view.zoom, view.y - H / 2 / view.zoom, view.zoom);
        draw();
    };

    const draw = () => {
        if (! view) return; // the theme can change before the map has a size
        const { zoom } = view;
        const ratio = canvas.width / W;
        const style = getComputedStyle(section);
        const ink = (name) => style.getPropertyValue(`--map-${name}`).trim();
        const [left, top, right, bottom] = [view.x - W / 2 / zoom, view.y - H / 2 / zoom, view.x + W / 2 / zoom, view.y + H / 2 / zoom];
        const seen = rings.filter((ring) => ring.right > left - 60 && ring.left < right + 60 && ring.bottom > top - 60 && ring.top < bottom + 60 && (ring.right - ring.left + ring.bottom - ring.top) * zoom > 1.5);
        const each = (work) => seen.forEach((ring) => work(ring.path));

        pen.setTransform(1, 0, 0, 1, 0, 0);
        pen.clearRect(0, 0, canvas.width, canvas.height);
        pen.setTransform(ratio * zoom, 0, 0, ratio * zoom, ratio * (W / 2 - view.x * zoom), ratio * (H / 2 - view.y * zoom));
        pen.lineJoin = pen.lineCap = 'round';

        // Meridians and parallels
        const step = [0.05, 0.1, 0.25, 0.5, 1, 2, 5].find((degrees) => degrees * 1000 * zoom > 110) ?? 5;
        pen.strokeStyle = ink('grid');
        pen.lineWidth = 1 / zoom;
        pen.beginPath();
        for (let lon = Math.ceil((left / 976 + 116) / step) * step; at(lon, 0)[0] < right; lon += step) {
            pen.moveTo(at(lon, 0)[0], top);
            pen.lineTo(at(lon, 0)[0], bottom);
        }
        for (let lat = Math.floor((21.5 - top / 1000) / step) * step; at(0, lat)[1] < bottom; lat -= step) {
            pen.moveTo(left, at(0, lat)[1]);
            pen.lineTo(right, at(0, lat)[1]);
        }
        pen.stroke();

        // Shallow water along the shore, unless the living water draws its own
        if (! ('ready' in waterCanvas.dataset)) {
            for (const [name, wide] of [['shoal', 0.13], ['shallow', 0.06]]) {
                pen.strokeStyle = ink(name);
                pen.lineWidth = Math.min(wide * 1000, 64 / zoom);
                each((path) => pen.stroke(path));
            }
        }

        // Land: the shore in paper, the inland a shade warmer in two steps, as height is tinted on a chart
        const whole = new Path2D();
        each((path) => whole.addPath(path));
        pen.save();
        pen.clip(whole);
        pen.fillStyle = ink('inland');
        pen.fill(whole);
        for (const [name, wide] of [['upland', 300], ['land', 110]]) {
            pen.strokeStyle = ink(name);
            pen.lineWidth = Math.min(wide, (wide / 1.6) / zoom);
            pen.stroke(whole);
        }
        pen.restore();
        pen.strokeStyle = ink('coast');
        pen.lineWidth = (zoom > 0.1 ? 1.5 : 1) / zoom;
        pen.stroke(whole);

        // Peaks
        if (zoom > 0.045) {
            const size = clamp(zoom * 60, 5, 11) / zoom;
            pen.strokeStyle = pen.fillStyle = ink('words');
            pen.lineWidth = 1.5 / zoom;
            for (const [, lon, lat] of PEAKS) {
                const [x, y] = at(lon, lat);
                pen.beginPath();
                pen.moveTo(x - size, y + size * 0.6);
                pen.lineTo(x, y - size * 0.7);
                pen.lineTo(x + size, y + size * 0.6);
                pen.stroke();
                pen.beginPath();
                pen.moveTo(x, y - size * 0.7);
                pen.lineTo(x + size, y + size * 0.6);
                pen.lineTo(x + size * 0.15, y + size * 0.6);
                pen.fill();
            }
        }

        // Routes: all of them while they are few, otherwise those of the port in question
        const { from, to } = picked;
        const about = hover?.ports.length === 1 ? hover.ports[0].name : '';
        const trace = ({ a, b, mid }) => {
            pen.beginPath();
            pen.moveTo(a.x, a.y);
            pen.quadraticCurveTo(mid[0], mid[1], b.x, b.y);
            pen.stroke();
        };
        pen.lineWidth = 2.25 / zoom;
        pen.setLineDash([0.5 / zoom, 7 / zoom]);
        for (const line of lines.values()) {
            const mine = [from, to ? '' : about, about].some((name) => name && (line.a.name === name || line.b.name === name)) && ! (from && to);
            if (! few && ! mine) continue;
            bend(line);
            pen.strokeStyle = mine || ! from ? ink('route') : ink('faint');
            trace(line);
        }
        const chosen = from && to && lines.get(key(from, to));
        if (chosen) {
            const [mx, my] = bend(chosen);
            const [start, end] = chosen.a.name === from ? [chosen.a, chosen.b] : [chosen.b, chosen.a];
            const t = drawn;
            pen.setLineDash([]);
            pen.lineWidth = 5 / zoom;
            pen.strokeStyle = ink('chosen');
            pen.beginPath();
            pen.moveTo(start.x, start.y);
            pen.quadraticCurveTo(start.x + (mx - start.x) * t, start.y + (my - start.y) * t,
                (1 - t) ** 2 * start.x + 2 * t * (1 - t) * mx + t * t * end.x, (1 - t) ** 2 * start.y + 2 * t * (1 - t) * my + t * t * end.y);
            pen.stroke();
        }
        pen.setLineDash([]);

        pen.setTransform(ratio, 0, 0, ratio, 0, 0);
        pen.textAlign = 'center';
        pen.textBaseline = 'middle';
        for (const { text, x, y, sea, dy, face } of scene.words) {
            pen.font = face;
            pen.fillStyle = ink(sea ? 'sea-words' : 'words');
            pen.fillText(text, sx(x), sy(y) + dy);
        }
    };

    /* ---------- Moving ---------- */

    let frame = 0;
    const run = (work, time, done) => {
        cancelAnimationFrame(frame);
        const begun = performance.now();
        const next = (now) => {
            const t = calm ? 1 : clamp((now - begun) / time, 0, 1);
            work(t < 0.5 ? 4 * t ** 3 : 1 - (-2 * t + 2) ** 3 / 2);
            if (t < 1) frame = requestAnimationFrame(next);
            else done?.();
        };
        next(calm ? begun + time : begun);
    };
    const glide = (goal, done) => {
        const start = view;
        const far = Math.hypot((goal.x - start.x) * start.zoom, (goal.y - start.y) * start.zoom) + Math.abs(Math.log(goal.zoom / start.zoom)) * 400;
        show(layout(goal));
        if (far < 4) {
            view = goal;
            place();
            return done?.();
        }
        run((t) => {
            const zoom = start.zoom * (goal.zoom / start.zoom) ** t;
            const share = Math.abs(goal.zoom / start.zoom - 1) < 0.01 ? t : (1 / start.zoom - 1 / zoom) / (1 / start.zoom - 1 / goal.zoom);
            view = { zoom, x: start.x + (goal.x - start.x) * share, y: start.y + (goal.y - start.y) * share };
            place();
        }, clamp(far * 0.9, 350, 900), done);
    };
    const zoomBy = (factor, px = W / 2, py = H / 2, smooth = true) => {
        const zoom = clamp(view.zoom * factor, Math.min(home().zoom, H / 20000), 4);
        const [x, y] = [view.x + (px - W / 2) / view.zoom, view.y + (py - H / 2) / view.zoom];
        const goal = { zoom, x: x - (px - W / 2) / zoom, y: y - (py - H / 2) / zoom };
        if (smooth) return glide(goal);
        view = goal;
        settle();
        place();
    };
    let settling = 0;
    const settle = () => {
        clearTimeout(settling);
        settling = setTimeout(() => show(layout(view)), 90);
    };

    tool('Zoom in', 'M12 5v14M5 12h14', () => zoomBy(1.8));
    tool('Zoom out', 'M5 12h14', () => zoomBy(1 / 1.8));
    const reset = tool('Show all ports', 'M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5', () => glide(home()));

    // Mouse: drag. Touch: two fingers move and pinch, one finger scrolls the page. Wheel: only with Ctrl or Cmd
    const fingers = new Map();
    let dragged = false;
    const spread = () => {
        const [a, b] = [...fingers.values()];
        return { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, gap: Math.hypot(a.x - b.x, a.y - b.y) };
    };
    map.addEventListener('pointerdown', (event) => {
        if (event.target.closest('.map-tools, .map-note')) return;
        dragged = false;
        fingers.set(event.pointerId, { x: event.clientX, y: event.clientY, x0: event.clientX, y0: event.clientY });
    });
    map.addEventListener('pointermove', (event) => {
        const finger = fingers.get(event.pointerId);
        if (! finger) return;
        const mouse = event.pointerType === 'mouse';
        if (mouse && ! event.buttons) return void fingers.clear();
        if (! dragged && fingers.size < 2 && (! mouse || Math.hypot(event.clientX - finger.x0, event.clientY - finger.y0) < 6)) return;
        if (! dragged) {
            dragged = true;
            cancelAnimationFrame(frame);
            map.setPointerCapture(event.pointerId);
            peek(null);
        }
        const box = map.getBoundingClientRect();
        if (fingers.size === 2) {
            const before = spread();
            [finger.x, finger.y] = [event.clientX, event.clientY];
            const after = spread();
            view = { ...view, x: view.x - (after.x - before.x) / view.zoom, y: view.y - (after.y - before.y) / view.zoom };
            return zoomBy(after.gap / Math.max(1, before.gap), after.x - box.left, after.y - box.top, false);
        }
        view = { ...view, x: view.x - (event.clientX - finger.x) / view.zoom, y: view.y - (event.clientY - finger.y) / view.zoom };
        [finger.x, finger.y] = [event.clientX, event.clientY];
        settle();
        place();
    });
    for (const end of ['pointerup', 'pointercancel']) addEventListener(end, (event) => fingers.delete(event.pointerId));
    map.addEventListener('click', (event) => {
        if (! dragged) return;
        event.stopPropagation(); // the end of a drag is not a tap on the port under it
        dragged = false;
    }, true);
    map.addEventListener('touchmove', (event) => event.touches.length === 2 && event.preventDefault(), { passive: false });
    map.addEventListener('wheel', (event) => {
        if (! event.ctrlKey && ! event.metaKey) return;
        event.preventDefault();
        const box = map.getBoundingClientRect();
        zoomBy(Math.exp(-event.deltaY * 0.004), event.clientX - box.left, event.clientY - box.top, false);
    }, { passive: false });

    /* ---------- Following the ticket ---------- */

    const read = () => {
        const { from, to, snag } = ticket();
        const changed = from !== picked.from || to !== picked.to;
        picked = { from, to, snag };
        return changed;
    };
    section.addEventListener('hero:change', () => {
        const changed = read();
        hover = null;
        if (! changed) return show(layout(view));
        drawn = picked.to && ! calm ? 0 : 1;
        glide(wanted(), () => drawn < 1 && run((t) => {
            drawn = t;
            draw();
        }, 700));
    });

    const size = () => {
        const [width, height] = [W, H];
        [W, H] = [map.clientWidth, map.clientHeight];
        if (! W || ! H || (view && W === width && H === height)) return;
        const ratio = Math.min(devicePixelRatio, 2);
        [canvas.width, canvas.height] = [Math.round(W * ratio), Math.round(H * ratio)];
        cancelAnimationFrame(frame);
        drawn = 1;
        // A list opening in the ticket makes the map taller on a phone: what is on it stays where it was
        view = view && small() && width === W ? { ...view, y: view.y + (H - height) / 2 / view.zoom } : wanted();
        show(layout(view));
    };
    read();
    size();
    new ResizeObserver(size).observe(map);
    new MutationObserver(draw).observe(document.documentElement, { attributeFilter: ['data-theme'] });
    document.fonts?.ready.then(() => view && show(layout(view)));
    map.dataset.ready = '';

    // The water comes last and may never come: the flat sea colour stays under the land then
    seaModule?.().then(({ above }) => {
        if (! above) return;
        water = above(waterCanvas, { land: rings.map((ring) => ring.d).join(''), box: [0, 0, 11224, 17500], onFail: () => {
            water = null;
            waterCanvas.remove();
            delete waterCanvas.dataset.ready;
            draw();
        } });
        if (view) place();
        new MutationObserver(draw).observe(waterCanvas, { attributeFilter: ['data-ready'] });
    }).catch(() => {});
}

document.querySelectorAll('[data-route-map]').forEach(chart);

document.querySelectorAll('[data-living-sea]').forEach((box) => {
    const photo = () => {
        const img = el('img', 'absolute inset-0 size-full object-cover object-[50%_62%]', null);
        img.src = box.dataset.livingSea;
        img.alt = '';
        box.replaceChildren(img);
    };
    if (! seaModule) return photo();
    seaModule().then(({ living }) => living(el('canvas', 'absolute inset-0 size-full opacity-0 transition-opacity duration-700 data-[ready]:opacity-100', box), { onFail: photo })).catch(photo);
});
