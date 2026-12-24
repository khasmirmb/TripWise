// A small low-poly harbour, drawn with three.js: a fast ferry leaves the pier, sails a loop out into the mist and
// comes back to dock; two vintas drift near shore. Tap a boat and it hops; drag sideways to look around.
//
// Mount contract: every element with `data-ferry-scene` gets the scene as a canvas filling it, behind its content.
//   <div data-ferry-scene class="relative h-[30rem] bg-base-200"><img data-ferry-scene-fallback ...> ...</div>
//   @vite('resources/js/hero-scene.js')        (only on pages that have a mount: this file carries three.js)
// - The sky is the mount's own background colour (the nearest opaque one), so the horizon melts into the page.
//   A dark background gives the night scene. It follows the light/dark theme switch.
// - A child marked `data-ferry-scene-fallback` (a photo) is hidden once WebGL has started, and stays if it cannot.
// - The canvas is decoration (aria-hidden). The page must make sense without it.
import * as THREE from 'three';

// Any CSS colour (daisyUI hands out oklch) as 0xrrggbb, or null when it is see-through
const probe = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
probe.canvas.width = probe.canvas.height = 1;
function cssColor(value) {
    probe.clearRect(0, 0, 1, 1);
    probe.fillStyle = value;
    probe.fillRect(0, 0, 1, 1);
    const [r, g, b, a] = probe.getImageData(0, 0, 1, 1).data;
    return a < 250 ? null : (r << 16) | (g << 8) | b;
}

function mount(host) {
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    let raf = 0;
    let dead = false;

    const canvas = document.createElement('canvas');
    canvas.setAttribute('aria-hidden', 'true');
    // Behind the mount's content, above its background (the mount is made its own stacking context below)
    canvas.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;z-index:-1;touch-action:pan-y pinch-zoom;opacity:0;transition:opacity .7s ease-out';

    let renderer;
    try {
        renderer = new THREE.WebGLRenderer({ canvas, antialias: true });
    } catch {
        return; // no WebGL: the fallback photo stays
    }
    if (getComputedStyle(host).position === 'static') host.style.position = 'relative';
    host.style.isolation = 'isolate';
    host.prepend(canvas);
    const photo = host.querySelector('[data-ferry-scene-fallback]');
    if (photo) photo.style.display = 'none';
    canvas.addEventListener('webglcontextlost', () => {
        dead = true;
        cancelAnimationFrame(raf);
        canvas.remove();
        if (photo) photo.style.display = '';
    });

    // The port's name tag, shown while the port is hovered. Theme colours come from the daisyUI variables
    const label = document.createElement('p');
    label.setAttribute('aria-hidden', 'true');
    label.textContent = 'Zamboanga Port';
    label.style.cssText = 'position:absolute;left:0;top:0;z-index:1;margin:0;padding:.25rem .625rem;white-space:nowrap;pointer-events:none;font-size:.875rem;font-weight:600;line-height:1.25rem;border-radius:.5rem;color:oklch(var(--bc));background:oklch(var(--b1));border:1px solid oklch(var(--bc));box-shadow:3px 3px 0 oklch(var(--bc));opacity:0;transition:opacity .15s ease-out';
    host.append(label);

    renderer.setPixelRatio(Math.min(devicePixelRatio, 2));
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;

    // Day and night. `sky` is only the fallback: the real sky colour is read from the page (see applyTheme)
    const THEMES = {
        light: { sky: 0xf5f5f2, sea: 0x5c93ad, glint: 0x6f8f9c, foam: 0xffffff, hemiSky: 0xffffff, hemiGround: 0xa9b9c2, hemi: 2.1, sun: 0xfff8ec, sunPower: 2.3, glintPower: 0.8, night: 0 },
        dark: { sky: 0x0e0e10, sea: 0x12343f, glint: 0x3a5560, foam: 0x7d98a2, hemiSky: 0x5d7396, hemiGround: 0x0a0c10, hemi: 0.75, sun: 0xa8c0ff, sunPower: 0.75, glintPower: 0.9, night: 1 },
    };
    const VIEW = { look: new THREE.Vector3(-2, 1.5, -20), dist: 70, height: 9.5, az: -0.03 };
    const CYCLE = 58; // seconds for the ferry's round trip…
    const DOCK = 7; // …of which this many alongside the pier

    const scene = new THREE.Scene();
    scene.fog = new THREE.Fog(0xffffff, 54, 92);
    const camera = new THREE.PerspectiveCamera(30, 1, 1, 220);
    const hemi = new THREE.HemisphereLight();
    const sun = new THREE.DirectionalLight();
    sun.position.set(-30, 34, 20);
    sun.target.position.set(-2, 0, -8);
    sun.castShadow = true;
    sun.shadow.mapSize.set(2048, 2048);
    Object.assign(sun.shadow.camera, { left: -42, right: 42, top: 42, bottom: -42, near: 1, far: 130 });
    sun.shadow.bias = -0.0004;
    sun.shadow.normalBias = 0.03;
    // A low light from beyond the horizon. It only matters to the sea: facets that catch it glint
    const glint = new THREE.DirectionalLight();
    glint.position.set(14, 10, -70);
    scene.add(hemi, sun, sun.target, glint);

    // ---- materials and small builders -------------------------------------------------------------------

    const lambert = (color, extra) => new THREE.MeshLambertMaterial({ color, flatShading: true, ...extra });
    const M = {
        white: lambert(0xf7f6f1),
        teal: lambert(0x0f766e),
        orange: lambert(0xfb923c),
        ink: lambert(0x23272e),
        steel: lambert(0xcdd3d6),
        glass: lambert(0x24323d, { emissive: 0xffc56e, emissiveIntensity: 0 }),
        lamp: lambert(0xfff1cf, { emissive: 0xffc56e, emissiveIntensity: 0 }),
        sand: lambert(0xe6d6ad),
        grass: lambert(0x7fb478),
        hill: lambert(0x55996a),
        hillFar: lambert(0x6ba67c),
        concrete: lambert(0xd8d3c6),
        wood: lambert(0xb08f69),
        pile: lambert(0x6c5a49),
        trunk: lambert(0x8d6e4f),
        leaf: lambert(0x2f8a57),
        roof: lambert(0x0f766e),
        boatWood: lambert(0x5b4030),
        bamboo: lambert(0xd8b872),
        puff: lambert(0xecece8),
        sail: lambert(0xffffff, { vertexColors: true, side: THREE.DoubleSide }),
        sea: new THREE.MeshPhongMaterial({ flatShading: true, shininess: 70 }),
        foam: new THREE.MeshBasicMaterial(),
    };
    const ROOF = new THREE.Color(0x0f766e);
    const ROOF_LIT = new THREE.Color(0x19b3a3);
    const SAIL = [0xd7263d, 0xf2b705, 0x1b9e5a, 0x1769c2, 0xe8590c]; // the vinta stripes

    const put = (parent, geometry, material, x = 0, y = 0, z = 0) => {
        const mesh = new THREE.Mesh(geometry, material);
        mesh.position.set(x, y, z);
        mesh.castShadow = mesh.receiveShadow = true;
        parent.add(mesh);
        return mesh;
    };
    const box = (w, h, d) => new THREE.BoxGeometry(w, h, d);
    const cyl = (top, bottom, h, sides = 6) => new THREE.CylinderGeometry(top, bottom, h, sides);
    const grow = (outline, sx, sz = sx) => outline.map(([x, z]) => [x * sx, z * sz]);

    // A top-view outline ([x, z] pairs) raised from y0 to y1; the bottom can be narrower than the top
    function prism(outline, y0, y1, bottomX = 1, bottomZ = 1) {
        const shape = new THREE.Shape(outline.map(([x, z]) => new THREE.Vector2(x, z)));
        const g = new THREE.ExtrudeGeometry(shape, { depth: 1, bevelEnabled: false });
        g.rotateX(Math.PI / 2); // the outline now lies in xz and the extrusion runs from y = 0 down to -1
        const p = g.attributes.position;
        for (let i = 0; i < p.count; i++) {
            const k = -p.getY(i); // 0 at the top, 1 at the bottom
            p.setXYZ(i, p.getX(i) * (1 + (bottomX - 1) * k), y1 + (y0 - y1) * k, p.getZ(i) * (1 + (bottomZ - 1) * k));
        }
        return g;
    }

    // Deterministic, so the sea and the foam look the same on every visit
    let seed = 7;
    const rand = () => (seed = (seed * 16807) % 2147483647) / 2147483647;

    // One wave function for everything that floats
    const wave = (x, z, t) =>
        Math.sin(x * 0.21 + t * 0.9) * 0.13 + Math.sin(z * 0.33 - t * 0.7) * 0.1 + Math.sin((x + z) * 0.12 + t * 0.5) * 0.11;

    // ---- the sea ----------------------------------------------------------------------------------------

    const seaGeo = new THREE.PlaneGeometry(150, 84, 75, 42);
    seaGeo.rotateX(-Math.PI / 2);
    seaGeo.translate(-4, 0, -12);
    const seaPos = seaGeo.attributes.position;
    // Nudge the grid so the facets are irregular
    const chop = new Float32Array(seaPos.count); // every vertex bobs on its own phase, which is what makes the facets
    for (let i = 0; i < seaPos.count; i++) {
        seaPos.setXYZ(i, seaPos.getX(i) + (rand() - 0.5) * 1.2, 0, seaPos.getZ(i) + (rand() - 0.5) * 1.2);
        chop[i] = rand() * 6.283;
    }
    put(scene, seaGeo, M.sea).castShadow = false;

    // ---- the ferry (bow towards +z) ---------------------------------------------------------------------

    const nightLights = new THREE.Group();

    function buildFerry() {
        const ship = new THREE.Group();
        // Long and low, like the fast craft on these routes: 14 units stem to stern, two passenger decks
        const hull = [[-1.5, -7], [1.5, -7], [1.6, 0.5], [1.25, 3.6], [0, 7.2], [-1.25, 3.6], [-1.6, 0.5]];
        put(ship, prism(grow(hull, 0.92, 0.97), -0.6, 0.42, 0.7, 0.86), M.teal); // waterline band
        put(ship, prism(hull, 0.42, 1.3, 0.92, 0.97), M.white);
        put(ship, box(0.5, 0.22, 0.7), M.ink, 0, 1.41, 5.1); // anchor winch on the foredeck

        const main = [[-1.38, -6], [1.38, -6], [1.38, 2.6], [0.8, 3.9], [-0.8, 3.9], [-1.38, 2.6]];
        put(ship, prism(main, 1.3, 2.3), M.white);
        for (let z = -5.35; z < 2.3; z += 0.85) put(ship, box(2.82, 0.42, 0.6), M.glass, 0, 1.84, z); // each box is a window on both sides
        put(ship, box(1.4, 0.42, 0.08), M.glass, 0, 1.84, 3.88);
        put(ship, prism(grow(main, 1.04, 1.01), 2.3, 2.38), M.steel);

        const upper = [[-1.15, -4.4], [1.15, -4.4], [1.15, 1.5], [0.7, 2.6], [-0.7, 2.6], [-1.15, 1.5]];
        put(ship, prism(upper, 2.38, 3.2), M.white);
        for (let z = -3.85; z < 0; z += 0.85) put(ship, box(2.36, 0.38, 0.6), M.glass, 0, 2.82, z);
        put(ship, box(2.36, 0.38, 1.3), M.glass, 0, 2.82, 0.8); // bridge: one wrap of glass
        put(ship, box(1.24, 0.38, 0.08), M.glass, 0, 2.82, 2.58);
        put(ship, prism(grow(upper, 1.06, 1.03), 3.2, 3.28), M.steel);
        for (const x of [-0.75, 0.75]) put(ship, cyl(0.2, 0.2, 0.7, 6), M.orange, x, 2.6, -5.2).rotation.x = Math.PI / 2; // life rafts aft

        const funnel = new THREE.Group();
        funnel.position.set(0, 3.28, -2.9);
        funnel.rotation.x = -0.16;
        ship.add(funnel);
        put(funnel, cyl(0.46, 0.6, 0.7), M.white, 0, 0.35, 0);
        put(funnel, cyl(0.42, 0.46, 0.34), M.orange, 0, 0.87, 0);
        put(funnel, cyl(0.39, 0.42, 0.14), M.ink, 0, 1.11, 0);
        ship.userData.funnel = funnel;

        put(ship, cyl(0.035, 0.05, 1.6, 5), M.steel, 0, 4.08, 0.9); // mast
        put(ship, box(1, 0.05, 0.05), M.steel, 0, 4.5, 0.9);
        put(ship, box(0.55, 0.08, 0.14), M.ink, 0, 3.72, 1.12);

        // Navigation lights, shown at night: red to port, green to starboard, white at the masthead
        const bulb = new THREE.SphereGeometry(0.09, 6, 4);
        for (const [color, x, y, z] of [[0xff4d4d, 1.2, 3.05, 1.9], [0x4dff88, -1.2, 3.05, 1.9], [0xfff3d6, 0, 4.95, 0.9]]) {
            const light = new THREE.Mesh(bulb, new THREE.MeshBasicMaterial({ color }));
            light.position.set(x, y, z);
            nightLights.add(light);
        }
        ship.add(nightLights);
        ship.userData.kind = 'boat';
        return ship;
    }

    // ---- a vinta: slim hull, bamboo outriggers, striped sail --------------------------------------------

    function buildVinta() {
        const boat = new THREE.Group();
        put(boat, prism([[-0.34, -1.6], [0.34, -1.6], [0.4, 0.6], [0, 2.3], [-0.4, 0.6]], -0.15, 0.42, 0.5, 0.85), M.boatWood);
        for (const x of [-1.45, 1.45]) put(boat, cyl(0.06, 0.06, 3.4, 5), M.bamboo, x, 0.2, 0.1).rotation.x = Math.PI / 2;
        for (const z of [-0.7, 1.0]) put(boat, box(2.9, 0.06, 0.08), M.bamboo, 0, 0.36, z);
        put(boat, cyl(0.04, 0.05, 3.4, 5), M.bamboo, 0, 2.05, 0.5);

        const positions = [];
        const colors = [];
        const color = new THREE.Color();
        const belly = (x) => 0.4 * (1 - (x / 1.3) ** 2);
        const top = (x) => 3.55 + x * 0.22;
        const foot = (x) => 0.95 - x * 0.05;
        SAIL.forEach((hex, i) => {
            const a = -1.3 + i * 0.52;
            const b = a + 0.52;
            positions.push(a, foot(a), belly(a), b, foot(b), belly(b), b, top(b), belly(b));
            positions.push(a, foot(a), belly(a), b, top(b), belly(b), a, top(a), belly(a));
            color.set(hex);
            for (let v = 0; v < 6; v++) colors.push(color.r, color.g, color.b);
        });
        const sailGeo = new THREE.BufferGeometry();
        sailGeo.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
        sailGeo.setAttribute('color', new THREE.Float32BufferAttribute(colors, 3));
        put(boat, sailGeo, M.sail, 0, 0, 0.55).rotation.y = 0.4;
        boat.userData.kind = 'boat';
        return boat;
    }

    // ---- the port, in "berth" coordinates: the ferry lies along +z at x = -3.85, the shore is at x = 8 ----

    function buildPalm(height) {
        const palm = new THREE.Group();
        put(palm, cyl(0.09, 0.15, height, 5), M.trunk, 0.12, height / 2, 0).rotation.z = -0.08;
        const frond = new THREE.ConeGeometry(0.3, 1.8, 4);
        frond.translate(0, 0.9, 0);
        frond.scale(0.3, 1, 1);
        for (let i = 0; i < 6; i++) {
            const pivot = new THREE.Group();
            pivot.position.set(0.24, height, 0);
            pivot.rotation.y = i * 1.047 + height;
            put(pivot, frond, M.leaf).rotation.z = -1.95 + (i % 2) * 0.32;
            palm.add(pivot);
        }
        return palm;
    }

    let lampLight;

    function buildPort() {
        const port = new THREE.Group();
        const harbour = new THREE.Group(); // the part that answers to the pointer
        harbour.userData.kind = 'port';
        port.add(harbour);

        // Land: a sand shelf, grass on top, a low headland behind
        const shore = [[8.5, 30], [7.4, 15], [8.2, 6], [8, -13], [6.4, -22], [9, -34], [5, -48], [10, -75], [80, -75], [80, 30]];
        const turf = [[11.5, 30], [10.4, 15], [11, 7], [11, -13.5], [9.2, -22], [12, -34], [8.4, -48], [13, -75], [80, -75], [80, 30]];
        put(port, prism(shore, -0.6, 0.45, 1.04, 1.02), M.sand);
        put(port, prism(turf, 0.45, 0.7), M.grass);
        const dome = new THREE.IcosahedronGeometry(1, 1);
        for (const [x, z, r, h, material] of [[27, -30, 11, 5.5, M.hill], [40, -6, 15, 8, M.hill], [24, -54, 12, 6.5, M.hillFar], [54, -40, 19, 11, M.hillFar], [31, 18, 10, 4.5, M.hill]]) {
            const hill = put(port, dome, material, x, 0.6, z);
            hill.scale.set(r, h, r * 0.8);
            hill.rotation.y = x;
        }
        for (const [x, z, h] of [[10.3, 9.5, 3.4], [12.2, 12.4, 2.7], [10.6, -16, 3.1], [12.6, -19, 3.7], [20.6, 3.5, 3]]) {
            const palm = buildPalm(h);
            palm.position.set(x, 0.6, z);
            port.add(palm);
        }

        // Quay and terminal
        put(harbour, box(11, 1.7, 18.5), M.concrete, 13.5, 0.25, -3);
        put(harbour, box(5, 2.6, 10), M.white, 14.6, 2.4, -4);
        put(harbour, box(5.9, 0.24, 10.9), M.roof, 14.6, 3.82, -4);
        put(harbour, box(0.1, 0.8, 8.6), M.glass, 12.08, 2.85, -4);
        put(harbour, box(3.8, 0.8, 0.1), M.glass, 14.6, 2.85, 1.02);
        put(harbour, box(0.1, 1.2, 1.3), M.orange, 12.08, 1.7, -1.6); // door
        put(harbour, box(1.8, 1.5, 1.8), M.white, 15.6, 4.69, -7.6); // lookout on the roof
        put(harbour, box(1.86, 0.5, 1.86), M.glass, 15.6, 4.95, -7.6);
        put(harbour, box(2.2, 0.2, 2.2), M.roof, 15.6, 5.54, -7.6);
        put(harbour, box(3.6, 0.14, 2.7), M.roof, 10.1, 2.95, -2.2); // canopy towards the pier
        for (const x of [8.5, 11.6]) for (const z of [-3.35, -1.05]) put(harbour, cyl(0.06, 0.06, 1.8), M.ink, x, 2, z);
        // Cargo waiting on the quay, in vinta colours
        [[9.7, 1.65, -8.6, 0], [9.7, 1.65, -10.3, 1], [11.3, 1.65, -9.4, 3], [9.7, 2.75, -9.4, 2]].forEach(([x, y, z, c]) => {
            put(harbour, box(1.5, 1.1, 1.1), lambert(SAIL[c]), x, y, z);
        });

        // Walkway and pier head on pylons
        put(harbour, box(6.7, 0.3, 2.2), M.wood, 4.75, 0.95, -2.2);
        put(harbour, box(3.5, 0.3, 14), M.wood, -0.25, 0.95, -1);
        const pile = cyl(0.17, 0.17, 2);
        for (const z of [-7.4, -4.2, -1, 2.2, 5.4]) for (const x of [-1.7, 1.2]) put(harbour, pile, M.pile, x, -0.1, z);
        for (const x of [3.4, 6.2]) for (const z of [-3.1, -1.3]) put(harbour, pile, M.pile, x, -0.1, z);
        for (const z of [-6.5, -2.5, 1.5, 5]) put(harbour, cyl(0.13, 0.17, 0.4), M.ink, -1.65, 1.3, z); // bollards
        for (const z of [-5, -1, 3]) put(harbour, box(0.16, 0.7, 0.9), M.ink, -2.08, 0.75, z); // fenders
        for (const z of [5.4, -7.4]) {
            put(harbour, cyl(0.05, 0.07, 3), M.ink, 1.1, 2.6, z);
            put(harbour, box(0.9, 0.07, 0.07), M.ink, 0.7, 4.1, z);
            put(harbour, box(0.34, 0.12, 0.22), M.lamp, 0.35, 4.02, z);
        }
        lampLight = new THREE.PointLight(0xffc878, 0, 24, 1.6);
        lampLight.position.set(0.35, 3.8, 5.4);
        harbour.add(lampLight);

        port.position.set(6, 0, -2);
        port.rotation.y = 0.5;
        port.userData.harbour = harbour;
        return port;
    }

    const port = buildPort();
    const harbour = port.userData.harbour;
    const ferry = buildFerry();
    const vintas = [
        { boat: buildVinta(), cx: -8, cz: 1, rx: 4.2, rz: 2.4, period: 80, phase: 0.6 },
        { boat: buildVinta(), cx: -1.5, cz: -19, rx: 1.8, rz: 1.4, period: 110, phase: 3.4 },
    ];
    scene.add(port, ferry, ...vintas.map((v) => v.boat));
    port.updateMatrixWorld(true);

    // The ferry's round trip: off the berth towards the camera, across the foreground, out into the mist and back
    const berth = (z) => port.localToWorld(new THREE.Vector3(-3.85, 0, z));
    const path = new THREE.CatmullRomCurve3(
        [berth(-1), berth(6), ...[[4.5, 10.5], [-4, 12.5], [-14, 9.5], [-22, 0], [-25, -14], [-21, -27], [-12, -34]].map(([x, z]) => new THREE.Vector3(x, 0, z)), berth(-28), berth(-15), berth(-7)],
        true,
        'centripetal',
    );
    const pathLength = path.getLength();

    // ---- foam and funnel smoke: hard-edged flecks that swell and shrink, no transparency ------------------

    const foamGeo = new THREE.CircleGeometry(1, 6);
    foamGeo.rotateX(-Math.PI / 2);
    const pool = (count, geometry, material) =>
        Array.from({ length: count }, () => {
            const mesh = new THREE.Mesh(geometry, material);
            mesh.visible = false;
            scene.add(mesh);
            return { mesh, age: 0, life: 1, size: 1, vx: 0, vy: 0, vz: 0 };
        });
    const foam = pool(72, foamGeo, M.foam);
    const puffs = pool(8, new THREE.IcosahedronGeometry(1, 0), M.puff);
    const cursor = new Map();
    function spawn(list, x, y, z, size, life, vx = 0, vy = 0, vz = 0) {
        const i = ((cursor.get(list) ?? 0) + 1) % list.length;
        cursor.set(list, i);
        Object.assign(list[i], { age: 0, life, size, vx, vy, vz });
        list[i].mesh.position.set(x, y, z);
        list[i].mesh.rotation.y = rand() * 6;
        list[i].mesh.visible = true;
    }

    // ---- state ------------------------------------------------------------------------------------------

    const P = new THREE.Vector3();
    const T = new THREE.Vector3();
    const anchor = new THREE.Vector3();
    const ray = new THREE.Raycaster();
    const ndc = new THREE.Vector2();
    const pointer = { x: 0, y: 0 }; // -1..1 across the mount
    const eased = { x: 0, y: 0 };
    let t = DOCK - 1.2; // start just before the lines are cast off
    let lastU = 0;
    let wakeDue = 0;
    let side = 1;
    let puffsDue = 0;
    let puffClock = 0;
    let orbit = 0;
    let orbitTo = 0;
    let aiming = false; // the pointer is over the scene, not over a link or a form control
    let pointerMoved = false;
    let hovered = null;
    let portPinnedUntil = 0;
    let down = null;
    let dragging = false;

    // Sit a boat on the water: height, pitch and roll all come from the wave function under it
    function ride(boat, x, z, yaw, half, beam) {
        const hx = Math.sin(yaw);
        const hz = Math.cos(yaw);
        const poked = t - (boat.userData.poked ?? -9);
        const hop = poked < 0.5 ? Math.sin((poked / 0.5) * Math.PI) * 0.5 : 0;
        const rock = poked < 2.5 ? Math.sin(poked * 12) * Math.exp(-poked * 2.6) * 0.2 : 0;
        boat.position.set(x, wave(x, z, t) * 0.7 + hop, z);
        boat.rotation.set(0, yaw, 0);
        boat.rotateX(-((wave(x + hx * half, z + hz * half, t) - wave(x - hx * half, z - hz * half, t)) / (2 * half)) * 0.8);
        boat.rotateZ(((wave(x + hz * beam, z - hx * beam, t) - wave(x - hz * beam, z + hx * beam, t)) / (2 * beam)) * 0.8 + rock);
    }

    function pick() {
        if (!aiming) return null;
        ray.setFromCamera(ndc, camera);
        let hit = ray.intersectObjects([ferry, harbour, ...vintas.map((v) => v.boat)], true)[0]?.object;
        while (hit && !hit.userData.kind) hit = hit.parent;
        return hit ?? null;
    }

    function step(dt) {
        t += dt;

        for (let i = 0; i < seaPos.count; i++) seaPos.setY(i, wave(seaPos.getX(i), seaPos.getZ(i), t) + Math.sin(t * 1.1 + chop[i]) * 0.14);
        seaPos.needsUpdate = true;

        // Ferry: wait at the berth, then ease out along the loop and ease back in
        const s = Math.max(0, ((t % CYCLE) - DOCK) / (CYCLE - DOCK));
        const u = s * s * (3 - 2 * s);
        const speed = (((u - lastU + 1) % 1) * pathLength) / dt;
        lastU = u;
        path.getPointAt(u, P);
        path.getTangentAt(u, T);
        ride(ferry, P.x, P.z, Math.atan2(T.x, T.z), 5.5, 1.3);

        // Wake: one pair of flecks for every 0.8 units travelled, stern wash plus a bow wave peeling off
        wakeDue += speed * dt;
        while (wakeDue > 0.8) {
            wakeDue -= 0.8;
            side = -side;
            const nx = T.z * side;
            const nz = -T.x * side;
            spawn(foam, P.x - T.x * 7 + nx * 0.6, 0, P.z - T.z * 7 + nz * 0.6, 0.55 + rand() * 0.4, 3.6);
            spawn(foam, P.x + T.x * 4.2 + nx * 1.4, 0, P.z + T.z * 4.2 + nz * 1.4, 0.3 + rand() * 0.2, 2.4, nx * 0.9, 0, nz * 0.9);
        }

        // A poke makes the funnel cough a few puffs
        puffClock -= dt;
        if (puffsDue > 0 && puffClock <= 0) {
            puffsDue--;
            puffClock = 0.11;
            ferry.userData.funnel.localToWorld(anchor.set(0, 1.15, 0));
            spawn(puffs, anchor.x, anchor.y, anchor.z, 0.34 + rand() * 0.16, 1.5, -T.x * 0.6, 1.5, -T.z * 0.6);
        }

        for (const v of vintas) {
            const a = v.phase + (t / v.period) * Math.PI * 2;
            ride(v.boat, v.cx + Math.cos(a) * v.rx, v.cz + Math.sin(a) * v.rz, Math.atan2(-Math.sin(a) * v.rx, Math.cos(a) * v.rz), 1.6, 1.4);
        }

        for (const list of [foam, puffs]) {
            for (const f of list) {
                if (!f.mesh.visible) continue;
                f.age += dt;
                if (f.age >= f.life) {
                    f.mesh.visible = false;
                    continue;
                }
                const p = f.mesh.position;
                p.x += f.vx * dt;
                p.y += f.vy * dt;
                p.z += f.vz * dt;
                if (list === foam) p.y = wave(p.x, p.z, t) + 0.06;
                f.mesh.scale.setScalar(f.size * Math.sin(Math.PI * Math.sqrt(f.age / f.life)) + 0.001);
            }
        }

        // Camera: fixed three-quarter view; it leans a little with the pointer and swings a few degrees on a drag
        const ease = Math.min(1, dt * 4);
        eased.x += (pointer.x - eased.x) * ease;
        eased.y += (pointer.y - eased.y) * ease;
        orbit += (orbitTo - orbit) * Math.min(1, dt * 6);
        const az = VIEW.az + orbit + eased.x * 0.028;
        camera.position.set(VIEW.look.x + Math.sin(az) * VIEW.dist, VIEW.height - eased.y * 0.6, VIEW.look.z + Math.cos(az) * VIEW.dist);
        camera.lookAt(VIEW.look);

        if (pointerMoved) {
            pointerMoved = false;
            camera.updateMatrixWorld();
            hovered = pick();
            host.style.cursor = dragging ? 'grabbing' : hovered ? 'pointer' : '';
        }

        // Port: the roofs brighten and its name tag shows while it is hovered (or for a moment after a tap)
        const lit = hovered?.userData.kind === 'port' || t < portPinnedUntil;
        M.roof.color.lerp(lit ? ROOF_LIT : ROOF, Math.min(1, dt * 9));
        label.style.opacity = lit ? 1 : 0;
        if (lit) {
            camera.updateMatrixWorld();
            harbour.localToWorld(anchor.set(14.6, 6.6, -4)).project(camera);
            label.style.transform = `translate(${((anchor.x + 1) / 2) * host.clientWidth}px, ${((1 - anchor.y) / 2) * host.clientHeight}px) translate(-50%, -100%)`;
        }
    }

    const render = () => {
        if (dead) return;
        renderer.render(scene, camera);
        canvas.style.opacity = 1; // fades in on the first frame
    };

    // ---- theme, size, visibility ------------------------------------------------------------------------

    // The sky is whatever colour is behind the mount, so the far water fades into the page itself
    function applyTheme() {
        let sky = null;
        for (let el = host; el && sky === null; el = el.parentElement) sky = cssColor(getComputedStyle(el).backgroundColor);
        const fallback = THEMES[document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light'];
        sky ??= fallback.sky;
        const luminance = (0.2126 * (sky >> 16) + 0.7152 * ((sky >> 8) & 255) + 0.0722 * (sky & 255)) / 255;
        const c = luminance < 0.25 ? THEMES.dark : THEMES.light;
        renderer.setClearColor(sky);
        scene.fog.color.set(sky);
        M.sea.color.set(c.sea);
        M.sea.specular.set(c.glint);
        M.foam.color.set(c.foam);
        hemi.color.set(c.hemiSky);
        hemi.groundColor.set(c.hemiGround);
        hemi.intensity = c.hemi;
        sun.color.set(c.sun);
        sun.intensity = c.sunPower;
        glint.color.set(c.sun);
        glint.intensity = c.glintPower;
        M.glass.emissiveIntensity = M.lamp.emissiveIntensity = c.night;
        lampLight.intensity = c.night * 16;
        nightLights.visible = c.night > 0;
        if (!raf) render();
    }

    // Framing for any box. On a wide box the horizon sits a little above the middle and the pier right of centre:
    // room for a heading top-left, and the boats stay out of the bottom strip (a card may overlap it). A narrow
    // box has no room beside a heading, so the horizon drops to the middle and the pier is centred under it.
    function layout() {
        const w = host.clientWidth;
        const h = host.clientHeight;
        if (!w || !h) return;
        renderer.setSize(w, h, false);
        const aspect = w / h;
        const wide = aspect > 1.3;
        // A wide box gets a longer lens so the boats stay a decent size; a narrow one widens until the pier fits
        const halfWidth = Math.max(aspect * Math.tan(THREE.MathUtils.degToRad(wide ? 12 : 15)), 0.42);
        const halfHeight = halfWidth / aspect;
        camera.fov = THREE.MathUtils.radToDeg(2 * Math.atan(halfHeight));
        // Lens shift slides the picture without changing the perspective. 0.1286 is where the pier lies off the
        // camera's axis (as a tangent), so pierX is its distance from the centre in pixels before the shift.
        const pierX = (0.1286 / halfHeight) * (h / 2);
        camera.setViewOffset(w, h, pierX - w * (wide ? 0.17 : 0.06), h * (wide ? 0.07 : -0.03), w, h);
        if (!raf) render();
    }

    let onScreen = true;
    function frame(now) {
        raf = requestAnimationFrame(frame);
        const dt = Math.min((now - frame.last) / 1000, 0.05);
        frame.last = now;
        if (dt <= 0) return;
        step(dt);
        render();
    }
    function schedule() {
        const run = onScreen && !document.hidden && !still && !dead;
        if (run && !raf) {
            frame.last = performance.now();
            raf = requestAnimationFrame(frame);
        } else if (!run && raf) {
            cancelAnimationFrame(raf);
            raf = 0;
        }
    }

    applyTheme();
    new MutationObserver(applyTheme).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    new ResizeObserver(layout).observe(host);
    layout();

    if (still) {
        // Reduced motion: one still frame, taken a few seconds after the ferry has left
        for (let i = 0; i < 260; i++) step(1 / 30);
        render();
        return;
    }

    new IntersectionObserver(([entry]) => {
        onScreen = entry.isIntersecting;
        schedule();
    }).observe(host);
    document.addEventListener('visibilitychange', schedule);

    // ---- pointer: lean, hover, tap, drag -----------------------------------------------------------------
    // Listened for on the mount, so it also works through text laid over the scene; links and form controls are left alone

    const controls = 'a, button, input, select, textarea, label, summary';
    host.addEventListener('pointermove', (e) => {
        const r = host.getBoundingClientRect();
        pointer.x = ((e.clientX - r.left) / r.width) * 2 - 1;
        pointer.y = ((e.clientY - r.top) / r.height) * 2 - 1;
        ndc.set(pointer.x, -pointer.y);
        aiming = !e.target.closest(controls);
        pointerMoved = true;
        if (down) {
            const dx = e.clientX - down.x;
            dragging ||= Math.abs(dx) > 6;
            if (dragging) orbitTo = THREE.MathUtils.clamp((-dx / r.width) * 0.7, -0.17, 0.17);
        }
    });
    host.addEventListener('pointerleave', () => {
        pointer.x = pointer.y = 0;
        aiming = false;
        pointerMoved = true;
    });
    host.addEventListener('pointerdown', (e) => {
        if (e.target.closest(controls)) return;
        down = { x: e.clientX };
        dragging = false;
    });
    const release = (e) => {
        if (!down) return;
        if (!dragging && e.type === 'pointerup') {
            // A tap: boats hop, rock and (the ferry) puff; the port shows its name for a moment
            const r = host.getBoundingClientRect();
            ndc.set(((e.clientX - r.left) / r.width) * 2 - 1, -(((e.clientY - r.top) / r.height) * 2 - 1));
            aiming = true;
            camera.updateMatrixWorld();
            const hit = pick();
            if (hit?.userData.kind === 'boat') {
                hit.userData.poked = t;
                if (hit === ferry) puffsDue = 5;
            } else if (hit) {
                portPinnedUntil = t + 2.5;
            }
        }
        down = null;
        dragging = false;
        orbitTo = 0;
        pointerMoved = true;
        if (e.pointerType !== 'mouse') pointer.x = pointer.y = aiming = 0; // a finger leaves no hover behind
    };
    addEventListener('pointerup', release);
    addEventListener('pointercancel', release);
}

document.querySelectorAll('[data-ferry-scene]').forEach(mount);
