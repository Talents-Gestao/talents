/**
 * Constelação do palco de autenticação, em canvas 2D: nós em três profundidades que reagem ao ponteiro e as
 * partículas que convergem para desenhar o símbolo da marca. O laço para com a aba oculta ou o palco fora da tela.
 */
import { nodeCount } from '@/utils/authStage';

const LINK = 128;
const REACH = 190;
const ASSEMBLE_MS = 1500;
const ALERT_MS = 900;
const RIPPLE_MS = 900;
const ALERT_RGB = [255, 190, 130];

const ease = (t) => 1 - (1 - t) ** 3;
const mix = (a, b, t) => a.map((v, i) => Math.round(v + (b[i] - v) * t));
const rgba = (rgb, alpha) => `rgba(${rgb[0]},${rgb[1]},${rgb[2]},${alpha.toFixed(3)})`;

export function createConstellation(canvas, { host, colors, still = false, coarse = false }) {
    const ctx = canvas.getContext('2d');
    if (!ctx) {
        throw new Error('canvas 2D indisponível');
    }

    let width = 0;
    let height = 0;
    let nodes = [];
    let particles = [];
    let assembleStart = 0;
    let assembleDone = null;
    let ripples = [];
    let alertAt = -ALERT_MS;
    let frame = 0;
    let visible = true;
    let destroyed = false;
    const pointer = { x: -9999, y: -9999, px: 0, py: 0, tx: 0, ty: 0 };

    const build = () => {
        const count = nodeCount({
            width,
            height,
            coarse,
            cores: navigator.hardwareConcurrency,
            memory: navigator.deviceMemory,
        });
        nodes = Array.from({ length: count }, () => {
            const depth = [0.45, 0.7, 1][Math.floor(Math.random() * 3)];

            return {
                x: Math.random() * width,
                y: Math.random() * height,
                vx: (Math.random() - 0.5) * 0.3 * depth,
                vy: (Math.random() - 0.5) * 0.3 * depth,
                r: (Math.random() * 1.4 + 0.8) * depth,
                depth,
            };
        });
    };

    const resize = () => {
        const w = canvas.clientWidth;
        const h = canvas.clientHeight;
        if (!w || !h || (w === width && h === height)) {
            return;
        }
        width = w;
        height = h;
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.round(w * dpr);
        canvas.height = Math.round(h * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        build();
        particles = [];
        finishAssembly();
        draw(performance.now());
    };

    const finishAssembly = () => {
        if (assembleDone) {
            const done = assembleDone;
            assembleDone = null;
            done();
        }
    };

    const line = (ax, ay, bx, by, style, lineWidth) => {
        ctx.strokeStyle = style;
        ctx.lineWidth = lineWidth;
        ctx.beginPath();
        ctx.moveTo(ax, ay);
        ctx.lineTo(bx, by);
        ctx.stroke();
    };

    const dot = (x, y, r, style) => {
        ctx.fillStyle = style;
        ctx.beginPath();
        ctx.arc(x, y, r, 0, Math.PI * 2);
        ctx.fill();
    };

    function draw(now) {
        ctx.clearRect(0, 0, width, height);

        const alert = Math.max(0, 1 - (now - alertAt) / ALERT_MS);
        const lineRgb = alert ? mix(colors.line, ALERT_RGB, alert) : colors.line;
        const nodeRgb = alert ? mix(colors.node, ALERT_RGB, alert) : colors.node;
        ripples = ripples.filter((r) => now - r.at < RIPPLE_MS);

        pointer.px += (pointer.tx - pointer.px) * 0.05;
        pointer.py += (pointer.ty - pointer.py) * 0.05;

        const at = nodes.map((p) => {
            if (!still) {
                p.x += p.vx;
                p.y += p.vy;
                if (p.x < 0 || p.x > width) p.vx *= -1;
                if (p.y < 0 || p.y > height) p.vy *= -1;
            }

            let x = p.x + pointer.px * p.depth;
            let y = p.y + pointer.py * p.depth;
            const dx = pointer.x - x;
            const dy = pointer.y - y;
            const d = Math.hypot(dx, dy);
            const near = d < REACH ? 1 - d / REACH : 0;
            // Aproxima os nós do cursor sem alterar a trajetória deles.
            x += dx * near * 0.22;
            y += dy * near * 0.22;

            for (const ripple of ripples) {
                const age = (now - ripple.at) / RIPPLE_MS;
                const rx = x - ripple.x;
                const ry = y - ripple.y;
                const dist = Math.hypot(rx, ry) || 1;
                const push = Math.max(0, 1 - Math.abs(dist - age * 320) / 60) * (1 - age) * 26;
                x += (rx / dist) * push;
                y += (ry / dist) * push;
            }

            return { x, y, near, r: p.r, depth: p.depth };
        });

        for (let i = 0; i < at.length; i++) {
            const a = at[i];
            for (let j = i + 1; j < at.length; j++) {
                const b = at[j];
                const d = Math.hypot(a.x - b.x, a.y - b.y);
                if (d < LINK) {
                    const near = Math.min(a.near, b.near);
                    line(a.x, a.y, b.x, b.y, rgba(lineRgb, (0.24 + near * 0.6 + alert * 0.2) * (1 - d / LINK)), 0.8 + near);
                }
            }
            if (a.near) {
                line(a.x, a.y, pointer.x, pointer.y, rgba(lineRgb, a.near * 0.55), 1);
            }
            dot(a.x, a.y, a.r + a.near * 1.6, rgba(a.near > 0.25 ? [255, 255, 255] : nodeRgb, 0.35 + a.depth * 0.3 + a.near * 0.3));
        }

        if (particles.length) {
            drawParticles(now);
        }
    }

    function drawParticles(now) {
        const t = Math.min(1, (now - assembleStart) / ASSEMBLE_MS);
        const k = ease(t);
        const fade = t < 0.85 ? 1 : 1 - (t - 0.85) / 0.15;
        let previous = null;

        for (const p of particles) {
            const x = p.from[0] + (p.to[0] - p.from[0]) * k;
            const y = p.from[1] + (p.to[1] - p.from[1]) * k;
            if (previous && Math.hypot(x - previous[0], y - previous[1]) < 34) {
                line(previous[0], previous[1], x, y, rgba(colors.line, 0.55 * k * fade), 0.9);
            }
            dot(x, y, p.r, rgba([255, 255, 255], (0.35 + 0.55 * k) * fade));
            previous = [x, y];
        }

        if (t > 0.8) {
            finishAssembly();
        }
        if (t >= 1) {
            particles = [];
        }
    }

    const running = () => !destroyed && !still && visible && !document.hidden;

    const loop = (now) => {
        frame = 0;
        if (!running()) {
            return;
        }
        draw(now);
        frame = requestAnimationFrame(loop);
    };

    const wake = () => {
        if (!frame && running()) {
            frame = requestAnimationFrame(loop);
        }
    };

    const local = (event) => {
        const box = canvas.getBoundingClientRect();

        return [event.clientX - box.left, event.clientY - box.top];
    };

    const onMove = (event) => {
        if (event.pointerType === 'touch') {
            return;
        }
        [pointer.x, pointer.y] = local(event);
        pointer.tx = (width / 2 - pointer.x) * 0.03;
        pointer.ty = (height / 2 - pointer.y) * 0.03;
    };

    const onLeave = () => {
        pointer.x = pointer.y = -9999;
        pointer.tx = pointer.ty = 0;
    };

    const onDown = (event) => {
        const [x, y] = local(event);
        ripples.push({ x, y, at: performance.now() });
    };

    if (!still) {
        host.addEventListener('pointermove', onMove);
        host.addEventListener('pointerleave', onLeave);
        host.addEventListener('pointerdown', onDown);
        document.addEventListener('visibilitychange', wake);
    }

    const sizeObserver = new ResizeObserver(resize);
    sizeObserver.observe(canvas);
    const viewObserver = new IntersectionObserver((entries) => {
        visible = entries[entries.length - 1].isIntersecting;
        wake();
    });
    viewObserver.observe(canvas);
    resize();
    wake();

    return {
        /** Partículas partem de qualquer lugar do palco e pousam nos pontos (coordenadas do canvas). */
        assemble(targets, done) {
            if (still || !width) {
                done();

                return;
            }
            particles = targets.map((to) => ({
                to,
                from: [Math.random() * width, Math.random() * height],
                r: Math.random() * 1.2 + 0.8,
            }));
            assembleStart = performance.now();
            assembleDone = done;
            wake();
        },
        alert() {
            if (!still) {
                alertAt = performance.now();
            }
        },
        destroy() {
            destroyed = true;
            cancelAnimationFrame(frame);
            sizeObserver.disconnect();
            viewObserver.disconnect();
            host.removeEventListener('pointermove', onMove);
            host.removeEventListener('pointerleave', onLeave);
            host.removeEventListener('pointerdown', onDown);
            document.removeEventListener('visibilitychange', wake);
        },
    };
}
