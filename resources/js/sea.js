// The sea, twice: above() is the water under the home map, living() is the view from a boat.
// Import it lazily: it brings three.js with it, and no page should wait for that.
import * as THREE from 'three';

const TAU = Math.PI * 2;
const mix = (a, b, k) => a + (b - a) * k;
const smooth = (a, b, x) => {
    const k = Math.min(1, Math.max(0, (x - a) / (b - a)));
    return k * k * (3 - 2 * k);
};

// Same numbers on every visit, so the mountains never change shape
const seeded = (seed) => () => {
    seed = (seed + 0x6d2b79f5) | 0;
    let n = Math.imul(seed ^ (seed >>> 15), 1 | seed);
    n = (n + Math.imul(n ^ (n >>> 7), 61 | n)) ^ n;
    return ((n ^ (n >>> 14)) >>> 0) / 4294967296;
};

// ---- textures made here, so nothing is downloaded ------------------------------------------------------

const tile = (size, data) => {
    const texture = new THREE.DataTexture(data, size, size);
    texture.wrapS = texture.wrapT = THREE.RepeatWrapping;
    texture.magFilter = THREE.LinearFilter;
    texture.minFilter = THREE.LinearMipmapLinearFilter;
    texture.generateMipmaps = true;
    texture.anisotropy = 8;
    texture.needsUpdate = true;
    return texture;
};

// Ripples as slopes (r, g) and height (b): many small wave trains, each a whole number of waves wide so the tile
// repeats without a seam. Mipmaps flatten them with distance, which is what keeps far water from shimmering
function rippleTile(size = 256) {
    const random = seeded(7);
    const field = new Float32Array(size * size * 3);
    for (let i = 0; i < 48; i++) {
        const k = 2 + 30 * random() ** 1.7;
        const angle = (random() + random() + random() - 1.5) * 1.5;
        const kx = Math.round(Math.sin(angle) * k), ky = Math.round(Math.cos(angle) * k) || 1;
        const length = Math.hypot(kx, ky), height = length ** -1.75, phase = random() * TAU;
        const turnX = Math.cos((kx / size) * TAU), turnY = Math.sin((kx / size) * TAU);
        for (let y = 0, at = 0; y < size; y++) {
            const a = (ky * y / size) * TAU + phase;
            let c = Math.cos(a) * height, s = Math.sin(a) * height;
            for (let x = 0; x < size; x++, at += 3) {
                field[at] += c * kx;
                field[at + 1] += c * ky;
                field[at + 2] += s;
                const before = c;   // the next step of the wave, without a sine
                c = c * turnX - s * turnY;
                s = s * turnX + before * turnY;
            }
        }
    }
    let slope = 0, high = 0;
    for (let at = 0; at < field.length; at += 3) {
        slope = Math.max(slope, Math.abs(field[at]), Math.abs(field[at + 1]));
        high = Math.max(high, Math.abs(field[at + 2]));
    }
    const data = new Uint8Array(size * size * 4);
    for (let i = 0; i < size * size; i++) {
        data[i * 4] = 127.5 + (field[i * 3] / slope) * 127;
        data[i * 4 + 1] = 127.5 + (field[i * 3 + 1] / slope) * 127;
        data[i * 4 + 2] = 127.5 + (field[i * 3 + 2] / high) * 127;
        data[i * 4 + 3] = 255;
    }
    return tile(size, data);
}

// Two soft noises (r, g) for wind and sky, and a billowing one (b) for clouds and tree crowns
function noiseTile(size = 256) {
    const random = seeded(21);
    const layer = (cells) => {
        const grid = Float32Array.from({ length: cells * cells }, random);
        return (x, y) => {
            const gx = (x / size) * cells, gy = (y / size) * cells, ix = gx | 0, iy = gy | 0;
            const fx = smooth(0, 1, gx - ix), fy = smooth(0, 1, gy - iy);
            const at = (a, b) => grid[(b % cells) * cells + (a % cells)];
            return mix(mix(at(ix, iy), at(ix + 1, iy), fx), mix(at(ix, iy + 1), at(ix + 1, iy + 1), fx), fy);
        };
    };
    const puffs = (cells) => {
        const dots = Float32Array.from({ length: cells * cells * 2 }, random);
        return (x, y) => {
            const gx = (x / size) * cells, gy = (y / size) * cells, ix = gx | 0, iy = gy | 0;
            let near = 2;
            for (let b = iy - 1; b <= iy + 1; b++) {
                for (let a = ix - 1; a <= ix + 1; a++) {
                    const at = (((b + cells) % cells) * cells + ((a + cells) % cells)) * 2;
                    near = Math.min(near, (a + dots[at] - gx) ** 2 + (b + dots[at + 1] - gy) ** 2);
                }
            }
            return Math.max(0, 1 - near);
        };
    };
    const octaves = (make, cells) => cells.map((n, i) => [make(n), 0.5 ** i]);
    const sets = [octaves(layer, [4, 8, 16, 32, 64]), octaves(layer, [4, 8, 16, 32, 64]), octaves(puffs, [6, 13, 27, 51])];
    const data = new Uint8Array(size * size * 4).fill(255);
    for (let y = 0; y < size; y++) {
        for (let x = 0; x < size; x++) {
            sets.forEach((set, channel) => {
                let sum = 0, weight = 0;
                for (const [read, w] of set) {
                    sum += read(x, y) * w;
                    weight += w;
                }
                data[(y * size + x) * 4 + channel] = (sum / weight) * 255;
            });
        }
    }
    return tile(size, data);
}

// ---- what both views share: when to draw, how sharp, and cleaning up -------------------------------------

const idle = { frame() {}, destroy() {} };

// realGpu: refuse a WebGL that is only imitated by the processor, which would freeze the page
function run(canvas, onFail, build, realGpu = false) {
    let renderer;
    try {
        renderer = new THREE.WebGLRenderer({ canvas, alpha: true, antialias: false, powerPreference: 'low-power', failIfMajorPerformanceCaveat: realGpu });
    } catch {
        onFail?.();
        return idle;
    }

    const still = matchMedia('(prefers-reduced-motion: reduce)');
    const isDark = () => document.documentElement.dataset.theme === 'dark';
    const owned = [];
    const own = (thing) => (owned.push(thing), thing);
    const quad = own(new THREE.PlaneGeometry(2, 2));

    let detail = 1, raf = 0, last = 0, since = 0, seconds = 20, seen = true, gone = false, gaps = [];
    const view = build({ renderer, own, quad });

    const draw = () => {
        view.draw(seconds);
        canvas.dataset.ready = '';
    };
    const size = () => {
        const { clientWidth: w, clientHeight: h } = canvas;
        if (! w || ! h) return;
        renderer.setPixelRatio(Math.min(devicePixelRatio, 1.5) * detail);
        renderer.setSize(w, h, false);
        view.size(w, h);
        if (! gone) draw();   // resizing empties the canvas
    };
    const tick = (now) => {
        raf = requestAnimationFrame(tick);
        const gap = now - last;
        last = now;
        seconds += Math.min(gap, 250) / 1000;
        gaps.push(gap);
        if (gaps.length > 4 && now - since > 750) {
            const typical = gaps.sort((a, b) => a - b)[gaps.length >> 1];
            gaps = [];
            since = now;
            canvas.dataset.frame = `${typical.toFixed(1)}ms, detail ${detail.toFixed(2)}`;
            if (typical > 22 && detail > 0.5) {
                detail = Math.max(0.5, detail * 0.8);
                return size();
            }
        }
        draw();
    };
    const pace = () => {
        const go = seen && ! document.hidden && ! still.matches && ! gone;
        if (go && ! raf) {
            last = since = performance.now();
            gaps = [];
            raf = requestAnimationFrame(tick);
        } else if (! go && raf) {
            cancelAnimationFrame(raf);
            raf = 0;
        }
    };
    const theme = () => {
        view.theme(isDark());
        if (! raf) draw();
    };

    const resized = new ResizeObserver(size);
    const watched = new IntersectionObserver((entries) => {
        seen = entries.at(-1).isIntersecting;
        pace();
    });
    const themed = new MutationObserver(theme);
    const destroy = () => {
        if (gone) return;
        gone = true;
        pace();
        [resized, watched, themed].forEach((observer) => observer.disconnect());
        still.removeEventListener('change', pace);
        document.removeEventListener('visibilitychange', pace);
        canvas.removeEventListener('webglcontextlost', lost);
        view.leave();
        owned.forEach((thing) => thing.dispose());
        renderer.dispose();
        delete canvas.dataset.ready;
    };
    const lost = () => {
        destroy();
        onFail?.();
    };

    view.theme(isDark());
    resized.observe(canvas);  // its first call sizes and draws
    watched.observe(canvas);
    themed.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    still.addEventListener('change', pace);
    document.addEventListener('visibilitychange', pace);
    canvas.addEventListener('webglcontextlost', lost);
    pace();

    return { destroy, redraw: () => raf || gone || draw() };
}

const rgb = (hex) => new THREE.Vector3(...[16, 8, 0].map((shift) => ((hex >> shift) & 255) / 255));

const COVER = `
varying vec2 vUv;
void main() { vUv = uv; gl_Position = vec4(position.xy, 0., 1.); }`;

// ==== VIEW A: the water under the map =====================================================================

// How far the shore is, for the part of the map in view: r falls off close to the land, g further out
const SHORE = [640, 448];

function shorePainter() {
    const [W, H] = SHORE, size = W * H;
    const paper = Object.assign(document.createElement('canvas'), { width: W, height: H });
    const pen = paper.getContext('2d', { willReadFrequently: true });
    const land = new Float32Array(size), data = new Uint8Array(size * 4).fill(255);
    const texture = new THREE.DataTexture(data, W, H);
    texture.magFilter = texture.minFilter = THREE.LinearFilter;

    // Three box blurs come close to a round one, and work where canvas filters do not
    const blur = (radius, channel) => {
        let from = land.slice(), to = new Float32Array(size);
        const pass = (count, length, step, stride) => {
            for (let line = 0; line < count; line++) {
                const start = line * stride, end = length - 1;
                let sum = 0;
                for (let i = -radius; i <= radius; i++) sum += from[start + Math.min(end, Math.max(0, i)) * step];
                for (let i = 0; i < length; i++) {
                    to[start + i * step] = sum / (radius * 2 + 1);
                    sum += from[start + Math.min(end, i + radius + 1) * step] - from[start + Math.max(0, i - radius) * step];
                }
            }
            [from, to] = [to, from];
        };
        for (let i = 0; i < 3; i++) {
            pass(H, W, 1, W);
            pass(W, H, W, 1);
        }
        for (let i = 0; i < size; i++) data[i * 4 + channel] = from[i];
    };

    return {
        texture,
        // reach: how wide the shallows are, in map units
        paint(path, [x, y, w, h], reach) {
            pen.setTransform(1, 0, 0, 1, 0, 0);
            pen.clearRect(0, 0, W, H);
            pen.setTransform(W / w, 0, 0, H / h, (-x * W) / w, (-y * H) / h);
            pen.fill(path);
            const pixels = pen.getImageData(0, 0, W, H).data;
            for (let i = 0; i < size; i++) land[i] = pixels[i * 4 + 3];
            const radius = (reach * W) / w / 2;
            blur(Math.max(1, Math.round(radius * 0.3)), 0);
            blur(Math.max(2, Math.round(radius)), 1);
            texture.needsUpdate = true;
        },
    };
}

const RINGS = 10;

// Drawn like the map it lies under: thin crests in a few flat tones, not a photo of water
const ABOVE = `
precision highp float;
varying vec2 vUv;
uniform sampler2D uNoise, uShore;
uniform vec2 uSize, uOrigin;
uniform vec4 uBox;
uniform float uZoom, uTime, uLand, uSharp;
uniform vec3 uSea, uTrough, uCrest, uShoal, uShallow, uGlint;
uniform vec3 uRings[${RINGS}];

// How much of a pixel lies inside an edge that is d CSS pixels away
float ink(float d) { return clamp(d * uSharp + .5, 0., 1.); }

// One wave train running along dir, its crests a space apart. x: crest, y: the darker water behind it, z: glint
vec3 train(vec2 p, vec2 bend, vec2 dir, float space, float speed, float grow, float seed) {
    vec2 q = p + bend;
    float phase = dot(q, dir) / space - uTime * speed / space, row = floor(phase);
    float along = q.x * dir.y - q.y * dir.x, off = (fract(phase) - .5) * space * grow;

    // Every crest comes and goes along its length, so no line runs across the whole sea
    float here = texture2D(uNoise, vec2(along / 330. + uTime * .0060, row * .1371 + seed), -8.).r - .485;
    float thick = min(here * 11., 1.15);
    float crest = ink(thick * .5 - abs(off)) * step(0., here);
    float trough = ink(min(here * 46., space * grow * .30) - abs(off + space * grow * .30 + .6)) * step(0., here);

    float cell = floor(along / 11.), pick = fract(sin(dot(vec2(cell, mod(row, 512.)), vec2(12.9898, 78.233)) + seed) * 43758.5);
    float wink = max(0., sin(uTime * (.9 + pick) + pick * 40.));
    float dash = 1. - abs(fract(along / 11.) - .5) * 2.;
    float glint = step(.90, pick) * ink((wink * wink * wink * dash - .25) * 2.2 - abs(off)) * step(-.04, here);
    return vec3(crest, trough, glint);
}

vec3 trains(vec2 p, float grow) {
    vec2 bend = (texture2D(uNoise, p / 1150. + uTime * .0006).rg - .5) * 120. + (texture2D(uNoise, p.yx / 420.).rg - .5) * 14.;
    vec3 a = train(p, bend, vec2(.309, .951), 17., 8.5, grow, .13);
    vec3 b = train(p, bend * .8, vec2(-.087, .996), 22., 10.5, grow, .57);
    vec3 c = train(p, bend * 1.1, vec2(.602, .799), 14.5, 7., grow, .81);
    return vec3(max(a.x, max(b.x, c.x * .8)), max(a.y, b.y), max(a.z, max(b.z, c.z)));
}

void main() {
    vec2 css = vec2(vUv.x, 1. - vUv.y) * uSize, place = uOrigin + css / uZoom;

    // The water is fixed to the map. Zooming in, crests move apart until a finer set takes over: 14 to 30 pixels at any zoom
    float level = log2(uZoom), size = exp2(floor(level)), grow = exp2(fract(level)), next = smoothstep(.72, 1., fract(level));
    vec2 p = place * size;
    vec3 wave = trains(p, grow);
    if (next > 0.) wave = mix(wave, trains(p * 2., grow * .5), next);

    // Quietest behind the headline
    wave *= mix(.16, 1., smoothstep(.55, 1.25, length(css / vec2(min(700., uSize.x * 1.1), 320.))));

    float wide = texture2D(uNoise, p / 2600. + uTime * .0011).r + texture2D(uNoise, p / 1500. - uTime * .0014).g - 1.;
    vec3 sea = uSea * (1. + wide * .05);

    // Two hard-edged bands of shallows, like depth lines on a chart. steep turns the field into pixels, so edges stay sharp
    float outer = 0., inner = 0., foam = 0.;
    if (uLand > .5) {
        vec2 at = (place - uBox.xy) / uBox.zw, shore = texture2D(uShore, at).rg;
        vec2 dx = dFdx(shore), dy = dFdy(shore);
        vec2 steep = max(vec2(length(vec2(dx.x, dy.x)), length(vec2(dx.y, dy.y))) * uSharp, .002);
        float wobble = (texture2D(uNoise, p / 170. + uTime * .006).r - .5);
        outer = ink((shore.g - .10) / steep.g);
        inner = ink((shore.g - .30) / steep.g);
        float breath = .16 + .09 * sin(uTime * .9 + wobble * 7.) + wobble * .10;
        foam = ink(.75 - abs(shore.r - breath) / steep.r) * step(-.10, wobble);
    }
    sea = mix(sea, uShoal, outer);
    sea = mix(sea, uShallow, inner);

    sea = mix(sea, sea * uTrough, wave.y * (1. - outer * .6));
    sea = mix(sea, uCrest, wave.x * (1. - inner * .7));

    // Rings where the visitor moved or tapped
    float ring = 0.;
    for (int i = 0; i < ${RINGS}; i++) {
        float age = uTime - uRings[i].z;
        if (age < 0. || age > 2.6) continue;
        float d = length((place - uRings[i].xy) * uZoom), front = 6. + age * 34., fade = 1. - age / 2.6;
        ring = max(ring, ink(.8 * fade - abs(d - front)) * fade);
        ring = max(ring, ink(.6 * fade - abs(d - front * .62)) * fade * .8);
    }
    sea = mix(sea, uGlint, max(ring * .75, foam * .8));

    // The light falls across the sea from the upper right; glints gather along it
    float path = (css.x - uSize.x * .72 + (css.y - uSize.y * .5) * .55) / (uSize.x * .26);
    sea = mix(sea, uGlint, wave.z * mix(.25, 1., exp(-path * path)));

    gl_FragColor = vec4(sea, 1.);
}`;

export function above(canvas, { land, onFail } = {}) {
    const path = land && new Path2D(land);
    const uniforms = {
        uNoise: { value: null }, uShore: { value: null }, uSharp: { value: 1 },
        uSize: { value: new THREE.Vector2(1, 1) }, uOrigin: { value: new THREE.Vector2() }, uBox: { value: new THREE.Vector4() },
        uZoom: { value: 1 }, uTime: { value: 0 }, uLand: { value: land ? 1 : 0 },
        uSea: { value: null }, uTrough: { value: null }, uCrest: { value: null }, uShoal: { value: null }, uShallow: { value: null }, uGlint: { value: null },
        uRings: { value: Array.from({ length: RINGS }, () => new THREE.Vector3(0, 0, -9)) },
    };
    const { uSize: { value: size }, uOrigin: { value: origin }, uBox: { value: shown }, uRings: { value: rings } } = uniforms;
    const host = canvas.parentElement;
    let next = 0, at = [0, 0], when = 0;

    const drop = (event) => {
        const bounds = canvas.getBoundingClientRect(), x = event.clientX - bounds.left, y = event.clientY - bounds.top;
        if (event.type === 'pointermove' && (Math.hypot(x - at[0], y - at[1]) < 34 || event.timeStamp - when < 110)) return;
        at = [x, y];
        when = event.timeStamp;
        rings[next++ % RINGS].set(origin.x + x / uniforms.uZoom.value, origin.y + y / uniforms.uZoom.value, uniforms.uTime.value);
    };

    const scene = run(canvas, onFail, ({ renderer, own, quad }) => {
        uniforms.uNoise.value = own(noiseTile());
        const shore = path && shorePainter();
        if (shore) uniforms.uShore.value = own(shore.texture);
        const water = new THREE.Mesh(quad, own(new THREE.ShaderMaterial({ uniforms, vertexShader: COVER, fragmentShader: ABOVE, depthTest: false })));
        water.frustumCulled = false;
        const eye = new THREE.Camera();
        host.addEventListener('pointermove', drop, { passive: true });
        host.addEventListener('pointerdown', drop, { passive: true });

        // The shore is painted for the view and a margin around it, and again once the map has left that
        let painted = 0, paintedAt = -1e9;
        const keepShore = () => {
            const zoom = uniforms.uZoom.value, w = size.x / zoom, h = size.y / zoom;
            const inside = origin.x >= shown.x && origin.y >= shown.y && origin.x + w <= shown.x + shown.z && origin.y + h <= shown.y + shown.w;
            const now = performance.now();
            if ((inside && Math.abs(Math.log2(zoom / painted)) < 0.4) || now - paintedAt < 90) return;
            painted = zoom;
            paintedAt = now;
            shown.set(origin.x - w * 0.2, origin.y - h * 0.2, w * 1.4, h * 1.4);
            // Shallows are a real width when close, and a hairline of it when the whole country is in view
            shore.paint(path, shown.toArray(), Math.min(30, 12 + zoom * 45) / zoom);
        };

        return {
            size(w, h) {
                size.set(w, h);
                uniforms.uSharp.value = renderer.getPixelRatio();
            },
            theme(dark) {
                [uniforms.uSea.value, uniforms.uTrough.value, uniforms.uCrest.value, uniforms.uShoal.value, uniforms.uShallow.value, uniforms.uGlint.value] =
                    (dark ? [0x0e2a34, 0xdcdfe2, 0x2b505c, 0x13353f, 0x1a424c, 0xb4cdd2] : [0xaad7de, 0xf1f7f8, 0xd2edf0, 0xbce2e6, 0xd0ecec, 0xffffff]).map(rgb);
            },
            draw(time) {
                uniforms.uTime.value = time;
                if (shore) keepShore();
                renderer.render(water, eye);
            },
            leave() {
                host.removeEventListener('pointermove', drop);
                host.removeEventListener('pointerdown', drop);
            },
        };
    });
    if (scene === idle) return idle;

    return {
        // x, y: the map unit in the top left corner. zoom: CSS pixels per map unit
        frame(x, y, zoom) {
            origin.set(x, y);
            uniforms.uZoom.value = zoom;
            scene.redraw();
        },
        destroy: scene.destroy,
    };
}

// ==== VIEW B: the living sea ==============================================================================
// Everything far away is measured the way the eye sees it: across and up as a share of the distance ahead.
// SPAN is the part of that view painted once into a picture; the water reflects the same picture.

const SPAN = { left: -0.86, right: 0.86, bottom: -0.02, top: 0.41 };
const SEEN = `mix(vec2(${SPAN.left}, ${SPAN.bottom}), vec2(${SPAN.right}, ${SPAN.top}), vUv)`;
const EYE = 4.6; // metres above the water

const gradients = (() => {
    const random = seeded(5), east = new Float32Array(4096), north = east.map((_, i) => {
        const a = random() * TAU;
        east[i] = Math.cos(a);
        return Math.sin(a);
    });
    const corner = (ix, iy, fx, fy) => {
        const i = (Math.imul(ix, 73) + Math.imul(iy, 1481)) & 4095;
        return east[i] * fx + north[i] * fy;
    };
    return (x, y) => {
        const ix = Math.floor(x), iy = Math.floor(y), fx = x - ix, fy = y - iy;
        const u = fx * fx * (3 - 2 * fx), v = fy * fy * (3 - 2 * fy);
        return mix(mix(corner(ix, iy, fx, fy), corner(ix + 1, iy, fx - 1, fy), u),
            mix(corner(ix, iy + 1, fx, fy - 1), corner(ix + 1, iy + 1, fx - 1, fy - 1), u), v) * 1.5;
    };
})();
const fbm = (x, y, octaves) => {
    let sum = 0;
    for (let i = 0, size = 1; i < octaves; i++, size *= 2) sum += gradients(x * size + i * 17, y * size) / size;
    return sum;
};
const ridged = (x, y, octaves) => {
    let sum = 0, carry = 1;
    for (let i = 0, size = 1; i < octaves; i++, size *= 2) {
        const crest = (1 - Math.abs(gradients(x * size + i * 31, y * size))) ** 2;
        sum += (crest * carry) / size;
        carry = Math.min(1, crest * 1.3);
    }
    return sum / 1.9;
};

// Skylines, back to front: [across, up] points taken from the photo of the strait
const RANGES = [
    { from: 15, to: 20, haze: 0.88, spurs: 4, crest: [[-0.9, 0.05], [-0.62, 0.085], [-0.45, 0.10], [-0.2, 0.085], [0.12, 0.10], [0.36, 0.125], [0.52, 0.132], [0.7, 0.10], [0.9, 0.08]] },
    { from: 7.5, to: 12, haze: 0.70, spurs: 6, crest: [[-0.9, 0.07], [-0.62, 0.108], [-0.46, 0.138], [-0.325, 0.172], [-0.22, 0.158], [-0.15, 0.142], [-0.07, 0.168], [0.0, 0.192], [0.05, 0.180], [0.12, 0.172], [0.2, 0.156], [0.36, 0.128], [0.6, 0.10], [0.9, 0.07]] },
    { from: 5, to: 6.6, haze: 0.50, spurs: 7, crest: [[-0.9, 0.03], [-0.55, 0.045], [-0.4, 0.07], [-0.31, 0.088], [-0.24, 0.080], [-0.16, 0.091], [-0.05, 0.084], [0.06, 0.082], [0.13, 0.06], [0.22, 0.076], [0.31, 0.083], [0.4, 0.062], [0.52, 0.052], [0.62, 0.06], [0.9, 0.04]] },
    { from: 4, to: 4.7, haze: 0.32, spurs: 9, crest: [[-0.9, 0.022], [-0.6, 0.016], [-0.42, 0.030], [-0.3, 0.024], [-0.12, 0.034], [-0.04, 0.044], [0.05, 0.034], [0.15, 0.028], [0.24, 0.034], [0.36, 0.022], [0.6, 0.028], [0.9, 0.02]] },
];
// Flat islets: [left end, right end, height of the trees, distance, haze]
const ISLETS = [[-0.56, -0.44, 0.0065, 3.6, 0.36], [0.135, 0.2, 0.0058, 3.6, 0.36], [0.335, 1.1, 0.0165, 2.2, 0.24]];

const along = (points, x) => {
    const i = Math.max(1, points.findIndex(([at]) => at >= x)), [x0, y0] = points[i - 1], [x1, y1] = points[i];
    return mix(y0, y1, smooth(x0, x1, x));
};

// A sheet of triangles, columns by rows; place(u, v) says where each point goes
function sheet(columns, rows, place) {
    const position = new Float32Array((columns + 1) * (rows + 1) * 3), index = [];
    for (let r = 0, at = 0; r <= rows; r++) {
        for (let c = 0; c <= columns; c++, at += 3) position.set(place(c / columns, r / rows), at);
    }
    for (let r = 0; r < rows; r++) {
        for (let c = 0; c < columns; c++) {
            const a = r * (columns + 1) + c, b = a + columns + 1;
            index.push(a, a + 1, b, b, a + 1, b + 1);
        }
    }
    const shape = new THREE.BufferGeometry();
    shape.setAttribute('position', new THREE.BufferAttribute(position, 3));
    shape.setIndex(index);
    return shape;
}

const mountain = ({ from, to, spurs, crest }, i) => sheet(480, 44, (u, v) => {
    const x = mix(-0.89, 0.89, u), w = v * 1.12, z = mix(from, to, w);
    const bend = fbm(x * 4 + i * 9, w * 1.5, 2) * 0.35;
    // Spurs run down towards the water, deepest halfway up; the skyline keeps the photo's shape
    const spur = ridged(x * spurs + bend + i * 40, w * 2.1 + i * 7, 5);
    const rise = Math.min(w, 1) ** 1.25 * (w > 1 ? 1 - (w - 1) * 3 : 1);
    const cut = 1 - (1 - spur) * mix(0.55, 0.14, smooth(0.35, 1, w));
    const rough = fbm(x * spurs * 5 + i * 3, w * 5, 4) * (i > 1 ? 0.005 : 0.0025) * Math.min(1, w * 3);
    return [x * z, (along(crest, x) * rise * cut * 1.08 + rough) * z - 0.004, -z];
});

const islet = ([left, right, tall, z], i) => sheet(640, 12, (u, v) => {
    const x = mix(left, right, u);
    const ends = smooth(0, 0.02 / (right - left) + 0.02, u) * smooth(0, 0.05, 1 - u);
    const crowns = 0.62 + 0.24 * fbm(x * 26 + i * 50, v * 2, 3) + 0.26 * Math.abs(gradients(x * 330, v * 5)) + 0.12 * gradients(x * 900, v * 9);
    const beach = 0.0017 * smooth(0, 0.03, u) * smooth(0, 0.25, v);
    return [x * z, (beach + tall * crowns * ends * smooth(0.3, 0.62, v)) * z - 0.0004, -z * (1 + v * 0.05)];
});

const LAND_VERTEX = `
varying vec3 vPlace, vNormal;
void main() { vPlace = position; vNormal = normal; gl_Position = projectionMatrix * viewMatrix * vec4(position, 1.); }`;

const LAND = `
precision highp float;
varying vec3 vPlace, vNormal;
uniform sampler2D uNoise;
uniform float uNight, uHaze, uIslet;
uniform vec3 uAir, uAirSun;

void main() {
    vec2 seen = vPlace.xy / -vPlace.z;
    vec3 n = normalize(vNormal);
    n *= sign(n.y + 1e-5);

    // Treetops: break up the light and the colour
    float crowns = texture2D(uNoise, seen * vec2(7., 11.)).b;
    float patchy = texture2D(uNoise, seen * vec2(1.7, 3.1) + .3).r;
    float fine = texture2D(uNoise, seen * vec2(37., 49.) + .7).b;

    vec3 sun = normalize(mix(vec3(-.80, .52, .30), vec3(.35, .75, .25), uNight));
    float light = clamp(dot(n, sun) * .85 + .16, 0., 1.);
    light *= .62 + .55 * crowns * mix(.45, 1.6, fine);

    vec3 forest = mix(vec3(.070, .125, .130), vec3(.150, .200, .155), patchy);
    vec3 colour = forest * (.45 + 1.35 * light) + vec3(.07, .065, .045) * light;
    if (uIslet > .5) {
        // A thin pale beach, a dark line under the trees, then sunlit crowns
        colour = mix(vec3(.11, .17, .12), vec3(.36, .43, .24), smoothstep(.002, .013, seen.y) * (.35 + .8 * fine) * (.5 + light * .7));
        colour = mix(vec3(.86, .78, .64), colour, smoothstep(.0014, .0021, seen.y));
    }
    colour = mix(colour, colour * vec3(.10, .15, .20) + vec3(.004, .008, .012), uNight);

    // Air: more of it far away and low down, warmer towards the sun
    float sunward = smoothstep(.55, -.75, seen.x);
    float low = (1. - uHaze) * .42 * exp(-max(seen.y, 0.) / .020) + (sunward - .4) * .10;
    colour = mix(colour, mix(uAir, uAirSun, sunward * .75), clamp(uHaze + low * (1. - uIslet), 0., .96));

    // Alpha tells the clouds what stands in front of them
    gl_FragColor = vec4(colour, step(.6, uHaze));
}`;

const SKY = `
precision highp float;
varying vec2 vUv;
uniform sampler2D uNoise;
uniform float uNight;
uniform vec2 uMoon;
uniform vec3 uLow, uMid, uHigh, uAir, uAirSun;

void main() {
    vec2 seen = ${SEEN};
    float up = max(seen.y, 0.);
    vec3 sky = mix(uLow, uMid, smoothstep(0., .20, up));
    sky = mix(sky, uHigh, smoothstep(.16, .46, up));
    sky = mix(sky, uAirSun, .45 * smoothstep(.5, -.9, seen.x) * smoothstep(.36, 0., up));

    // Thin sheets of high cloud, stretched flat by the distance
    float sheets = texture2D(uNoise, vec2(seen.x * .55 + up * .5, up * 3.1)).r * .62 + texture2D(uNoise, vec2(seen.x * 1.7, up * 10. + seen.x * .5)).g * .38;
    float veil = smoothstep(.46, .72, sheets) * smoothstep(.13, .22, up) * smoothstep(.41, .33, up);
    sky = mix(sky, mix(vec3(.90, .905, .885), vec3(.16, .205, .235), uNight), veil * .62);

    if (uNight > .5) {
        float off = length(seen - uMoon) / .0125;
        float spots = texture2D(uNoise, seen * 11.).r;
        sky += vec3(.08, .096, .104) * exp(-off * .42);
        sky = mix(sky, vec3(.95, .94, .88) * (.80 + .30 * smoothstep(.35, .65, spots)), smoothstep(1.06, .94, off));
        vec2 cell = floor(seen * 150.), at = fract(seen * 150.) - .5;
        float pick = fract(sin(dot(cell, vec2(12.99, 78.23))) * 43758.5);
        sky += vec3(.55, .60, .65) * step(.985, pick) * smoothstep(.16, 0., length(at)) * smoothstep(.10, .24, up) * (1. - veil);
    }
    // Under the horizon the picture only matters to reflections, which would find the foot of the land there
    gl_FragColor = vec4(seen.y < 0. ? uAir : sky, 1.);
}`;

const FAR_VERTEX = `
varying vec2 vUv;
void main() { vUv = uv; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.); }`;

const FAR = `
precision highp float;
varying vec2 vUv;
uniform sampler2D uPicture, uNoise;
uniform float uTime, uNight;

// A bank of low cloud: how much of it is here
float bank(vec2 at) {
    float drift = at.x - uTime * .0011;
    float lumps = texture2D(uNoise, vec2(drift * .95 + .12, .37)).r * .45 + texture2D(uNoise, vec2(drift * 2.2, .81)).g * .55;
    float tall = .014 + .066 * smoothstep(.38, .72, lumps);
    float puff = texture2D(uNoise, vec2(drift * 2.1, at.y * 3.0 - uTime * .0006)).b * .62
        + texture2D(uNoise, vec2(drift * 5.3 + uTime * .0009, at.y * 7.4)).b * .38;
    float up = (at.y - .086 + .012 * sin(drift * 9.)) / tall;
    return (puff - .50) * 2.3 + .62 - abs(up - .28) * mix(1.5, 1.05, step(.28, up)) - smoothstep(.58, .38, lumps) * .95;
}

void main() {
    vec4 far = texture2D(uPicture, vUv);
    vec2 seen = ${SEEN};
    vec3 colour = far.rgb;
    if (seen.y > .045 && seen.y < .24) {
        float here = bank(seen), lit = here - bank(seen + vec2(-.010, .012));
        float cover = smoothstep(.0, .62, here) * smoothstep(.0, .9, far.a) * smoothstep(.052, .078, seen.y);
        vec3 day = mix(vec3(.70, .765, .79), vec3(.965, .945, .915), clamp(.50 + lit * 1.15 + (seen.y - .09) * 4., 0., 1.));
        vec3 dark = mix(vec3(.115, .155, .185), vec3(.27, .325, .36), clamp(.40 + lit * .9, 0., 1.));
        colour = mix(colour, mix(day, dark, uNight), cover * .90);
    }
    gl_FragColor = vec4(colour, 1.);
}`;

// Travelling swell: [direction x, direction z, length in metres, height in metres]
const SWELL = [[0.22, 0.97, 47, 0.42], [-0.45, 0.89, 29, 0.22], [0.62, 0.78, 17, 0.115], [-0.12, 0.99, 9.6, 0.062], [0.80, 0.60, 6.1, 0.034]];
const swell = (body) => SWELL.map(([x, z, length, height]) => {
    const k = TAU / length;
    return body.replace(/DIR/g, `vec2(${x}, ${z})`).replace(/WAVE/g, k.toFixed(5)).replace(/SPEED/g, Math.sqrt(9.81 * k).toFixed(5))
        .replace(/HIGH/g, height.toFixed(4)).replace(/LONG/g, length.toFixed(1));
}).join('');

const WATER_VERTEX = `
uniform float uTime;
varying vec2 vFlat;
varying vec3 vPlace;
void main() {
    // The grid is a fan in front of the eye: rows close together near the boat, far apart at the horizon
    float away = 4. * pow(3000., position.y);
    vec2 flat0 = vec2(position.x * away * 1.05, -away);
    vec3 place = vec3(flat0.x, 0., flat0.y);
    ${swell(`{
        float a = dot(DIR, flat0) * WAVE - uTime * SPEED, on = 1. - smoothstep(LONG * 2.5, LONG * 5.5, away);
        place.y += sin(a) * HIGH * on;
        place.xz += DIR * cos(a) * HIGH * .85 * on;
    }`)}
    vFlat = flat0;
    vPlace = place;
    gl_Position = projectionMatrix * viewMatrix * vec4(place, 1.);
}`;

// Port lights on the far shore: [across, strength]
const LAMPS = [[-0.301, 0.9], [-0.286, 0.6], [-0.262, 1], [0.052, 0.8], [0.071, 0.55], [0.262, 0.85], [0.402, 0.5]];
const lamps = (body) => LAMPS.map(([x, power]) => body.replace('AT', x.toFixed(4)).replace('POWER', power.toFixed(2))).join('');

const WATER = `
precision highp float;
uniform sampler2D uPicture, uRipple, uNoise;
uniform float uTime, uNight, uGrain;
uniform vec3 uDeep, uScatter, uGlint, uHorizon, uSun;
varying vec2 vFlat;
varying vec3 vPlace;

vec2 ripple(vec2 p) { return texture2D(uRipple, p).xy * 2. - 1.; }

void main() {
    vec3 toEye = cameraPosition - vPlace;
    float away = length(toEye);
    toEye /= away;
    float blurred = away * away * uGrain;   // metres of water one pixel covers, front to back

    // Wind patches: ruffled water is dark, slicks between them are pale and smooth
    float wind = texture2D(uNoise, vFlat * vec2(.0031, .0068) + vec2(.0021, -.0032) * uTime).r * .6
        + texture2D(uNoise, vFlat * vec2(.0009, .0036) + vec2(.0007, -.0011) * uTime).g * .4;
    wind = smoothstep(.34, .66, wind);

    vec2 slope = vec2(0.);
    float loose = 0.;                       // waves too small to see here still blur the reflection
    ${swell(`{
        float on = 1. - smoothstep(LONG * .07, LONG * .32, blurred);
        slope += DIR * cos(dot(DIR, vFlat) * WAVE - uTime * SPEED) * WAVE * HIGH * on;
        loose += WAVE * WAVE * HIGH * HIGH * .5 * (1. - on);
    }`)}
    vec2 p = vFlat;
    // Each layer leaves before its tile gets small enough to show as a pattern, and a wider one carries on
    vec2 small = ripple(mat2(.95, .31, -.31, .95) * p / 73. + vec2(.004, -.013) * uTime) * .07
        + ripple(p / 21. + vec2(.012, -.034) * uTime) * .115 * (1. - smoothstep(1., 4., blurred))
        + ripple(mat2(.86, -.51, .51, .86) * p / 8.3 + vec2(-.031, -.066) * uTime) * .125 * (1. - smoothstep(.35, 1.4, blurred))
        + ripple(mat2(.80, .60, -.60, .80) * p / 3.1 + vec2(.055, -.120) * uTime) * .105 * (1. - smoothstep(.12, .6, blurred));
    slope += small * mix(.42, 1.2, wind);
    loose += .0042 * mix(.35, 1.2, wind) * smoothstep(.02, 2.5, blurred);

    vec3 n = normalize(vec3(-slope.x, 1., -slope.y));
    // Seen this low, a face that leans away hides behind the wave before it: turn it gently back into view
    float tilt = dot(n, toEye), facing = .5 * (tilt + sqrt(tilt * tilt + .006));
    n = normalize(n + toEye * (facing - tilt));
    vec3 r = reflect(-toEye, n);
    r.y = sqrt(r.y * r.y + .006) + sqrt(loose) * 3.;     // far off the eye meets the front of every small wave, which shows higher sky
    vec2 seen = r.xy / max(-r.z, .12);
    vec2 at = (seen - vec2(${SPAN.left}, ${SPAN.bottom})) / vec2(${(SPAN.right - SPAN.left).toFixed(3)}, ${(SPAN.top - SPAN.bottom).toFixed(3)});
    vec3 sky = texture2D(uPicture, clamp(at, .002, .998), 3.6 + sqrt(loose) * 26.).rgb;

    float mirror = .02 + .98 * pow(1. - facing, 5.) / (1. + loose * 20.);
    // Looking down you see into the water; light comes through where a wave leans towards you
    float lean = clamp(.5 + dot(slope, vec2(.25, .97)) * 1.9, 0., 1.);
    vec3 colour = mix(mix(uDeep, uScatter, lean * .55 + .12), sky, mirror);

    // Glitter: the share of small faces tilted just right to show the sun or the moon
    vec3 h = normalize(uSun + toEye);
    vec2 need = -h.xz / h.y - slope;
    float spread = mix(.0028, .0120, smoothstep(.01, 1.6, blurred)) + loose * .6;
    float glint = exp(-dot(need, need) / (2. * spread)) * .0030 / spread;
    float spark = texture2D(uRipple, p / 1.7 + vec2(.09, -.17) * uTime, -.7).b * texture2D(uRipple, p / 2.9 - vec2(.11, .06) * uTime, -.7).b;
    colour += uGlint * glint * mix(1., smoothstep(.18, .46, spark) * 2.2, .75) * (.3 + mirror);

    if (uNight > .5) {
        ${lamps(`{
            vec3 lamp = normalize(normalize(vec3(AT, .006, -1.)) + toEye);
            vec2 off = -lamp.xz / lamp.y - slope;
            colour += vec3(1., .66, .30) * .34 * POWER * exp(-off.x * off.x / .0009 - off.y * off.y / .05) * mirror * smoothstep(8., 60., away);
        }`)}
    }

    // The last stretch melts into the air over it
    colour = mix(colour, uHorizon, smoothstep(40., 1500., away) * .72);
    gl_FragColor = vec4(colour, 1.);
}`;

const LIGHTS = `
precision highp float;
varying vec2 vUv;
void main() {
    vec2 seen = ${SEEN};
    float on = 0.;
    ${lamps('on += POWER * smoothstep(.0019, .0005, length(seen - vec2(AT, .0062)));')}
    gl_FragColor = vec4(1., .78, .46, min(on, 1.));
}`;

const COPY = `
varying vec2 vUv;
uniform sampler2D uFrom;
void main() { gl_FragColor = texture2D(uFrom, vUv); }`;

const SUN = [-0.13, 0.30, -1], MOON = [0.2, 0.232, -1];
const PALETTE = {
    day: { uLow: 0xe6e6df, uMid: 0xccd7d6, uHigh: 0x86b4c0, uAir: 0x7ea5bb, uAirSun: 0xbccdd1, uDeep: 0x0f3a52, uScatter: 0x2d7083, uGlint: 0xfff4e2, uHorizon: 0xc6d4d8 },
    night: { uLow: 0x3a4d57, uMid: 0x1f2f39, uHigh: 0x0b141b, uAir: 0x1d2c36, uAirSun: 0x263842, uDeep: 0x050e14, uScatter: 0x0d2630, uGlint: 0xe8ecdf, uHorizon: 0x24343e },
};

export function living(canvas, { onFail } = {}) {
    const host = canvas.parentElement, look = { x: 0, y: 0, nowX: 0, nowY: 0 };
    const peek = ({ type, clientX, clientY }) => {
        const bounds = canvas.getBoundingClientRect(), away = type === 'pointerleave';
        look.x = away ? 0 : (clientX - bounds.left) / bounds.width - 0.5;
        look.y = away ? 0 : (clientY - bounds.top) / bounds.height - 0.5;
    };

    const { destroy } = run(canvas, onFail, ({ renderer, own, quad }) => {
        const uniforms = {
            uNoise: { value: own(noiseTile()) }, uRipple: { value: own(rippleTile()) }, uPicture: { value: null },
            uTime: { value: 0 }, uNight: { value: 0 }, uGrain: { value: 0 },
            uSun: { value: new THREE.Vector3() }, uMoon: { value: new THREE.Vector2(MOON[0], MOON[1]) },
            ...Object.fromEntries(Object.keys(PALETTE.day).map((name) => [name, { value: null }])),
        };
        const mesh = (shape, vertexShader, fragmentShader, more, extra) => {
            const it = new THREE.Mesh(shape, own(new THREE.ShaderMaterial({ vertexShader, fragmentShader, uniforms: { ...uniforms, ...extra }, ...more })));
            it.frustumCulled = false;
            return it;
        };
        const flat = { depthTest: false, depthWrite: false };

        // ---- the far view, painted once per theme and then only looked at
        const picture = own(new THREE.WebGLRenderTarget(2560, 640, { generateMipmaps: true, minFilter: THREE.LinearMipmapLinearFilter, depthBuffer: false }));
        uniforms.uPicture.value = picture.texture;
        const scenery = new THREE.Scene(), lit = mesh(quad, COVER, LIGHTS, { ...flat, transparent: true });
        const stand = (shape, haze, isIslet) => {
            shape.computeVertexNormals();
            scenery.add(mesh(own(shape), LAND_VERTEX, LAND, { side: THREE.DoubleSide }, { uHaze: { value: haze }, uIslet: { value: isIslet } }));
        };
        const sky = mesh(quad, COVER, SKY, flat);
        sky.renderOrder = -1;
        lit.renderOrder = 1;
        scenery.add(sky, lit);
        RANGES.forEach((range, i) => stand(mountain(range, i), range.haze, 0));
        ISLETS.forEach((land, i) => stand(islet(land, i), land[4], 1));
        const painter = new THREE.PerspectiveCamera();
        painter.projectionMatrix.makePerspective(SPAN.left, SPAN.right, SPAN.top, SPAN.bottom, 1, 40);
        const copier = mesh(quad, COVER, COPY, flat, { uFrom: { value: null } });

        // ---- what moves
        const sea = new THREE.Scene(), eye = new THREE.PerspectiveCamera(), reach = 6000;
        const far = mesh(own(new THREE.PlaneGeometry((SPAN.right - SPAN.left) * reach, (SPAN.top - SPAN.bottom) * reach)), FAR_VERTEX, FAR, flat);
        far.renderOrder = -1;
        sea.add(far, mesh(own(sheet(150, 230, (u, v) => [u * 2 - 1, v, 0])), WATER_VERTEX, WATER));
        let turn = 0;

        host.addEventListener('pointermove', peek, { passive: true });
        host.addEventListener('pointerleave', peek);

        return {
            size(w, h) {
                // A wide screen shows the whole range, a phone the main peak and the start of the islet
                const wide = Math.min(0.64, Math.max(0.3, (w / h) * 0.26)), tall = (wide * h) / w;
                eye.projectionMatrix.makePerspective(-wide / 2, wide / 2, tall * 0.6, -tall * 0.4, 0.5, 20000);
                turn = -mix(0.11, 0, smooth(0.3, 0.55, wide));
                uniforms.uGrain.value = (2 * tall) / h / EYE;
            },
            theme(dark) {
                uniforms.uNight.value = dark ? 1 : 0;
                uniforms.uSun.value.set(...(dark ? MOON : SUN)).normalize();
                Object.entries(PALETTE[dark ? 'night' : 'day']).forEach(([name, hex]) => (uniforms[name].value = rgb(hex)));
                lit.visible = dark;

                // Painted with smooth edges, copied to the picture that is kept, and the big one let go again
                const sharp = new THREE.WebGLRenderTarget(picture.width, picture.height, { samples: 4 });
                renderer.setRenderTarget(sharp);
                renderer.render(scenery, painter);
                copier.material.uniforms.uFrom.value = sharp.texture;
                renderer.setRenderTarget(picture);
                renderer.render(copier, painter);
                renderer.setRenderTarget(null);
                sharp.dispose();
            },
            draw(time) {
                uniforms.uTime.value = time;
                look.nowX += (look.x - look.nowX) * 0.035;
                look.nowY += (look.y - look.nowY) * 0.035;
                eye.position.y = EYE + Math.sin(time * 0.62) * 0.09 + Math.sin(time * 0.37) * 0.06;
                eye.rotation.set(-look.nowY * 0.018 + Math.sin(time * 0.51) * 0.0014, turn - look.nowX * 0.075, Math.sin(time * 0.43) * 0.0028);
                far.position.set(0, eye.position.y + ((SPAN.top + SPAN.bottom) / 2) * reach, -reach);
                renderer.render(sea, eye);
            },
            leave() {
                host.removeEventListener('pointermove', peek);
                host.removeEventListener('pointerleave', peek);
            },
        };
    }, true);
    return { destroy };
}
