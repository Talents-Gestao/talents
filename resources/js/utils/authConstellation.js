/**
 * Canvas do palco de autenticação: constelação em três profundidades que reage ao ponteiro, partículas que
 * desenham o símbolo da marca e o modo foco do campo de senha. Um só laço, parado com a aba oculta ou o palco
 * fora da tela.
 *
 * O canvas fica por cima da marca (para as luzes passarem sobre as linhas); a constelação e o halo têm o
 * contorno dela recortado, então continuam parecendo atrás.
 */
import {
    FOCUS_OPACITY,
    FOCUS_SPEED,
    breathingRoom,
    createLights,
    createTween,
    pointAlong,
    smooth,
} from '@/utils/authFocus';
import { nodeCount } from '@/utils/authStage';

const LINK = 128;
const REACH = 190;
const ASSEMBLE_MS = 1500;
const ALERT_MS = 900;
const RIPPLE_MS = 900;
const PULSE_MS = 700;
const HALO_MS = 3000;
const PUNCH_MS = 500;
const ALERT_RGB = [255, 190, 130];
const WHITE = [255, 255, 255];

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
    let dpr = 1;
    let nodes = [];
    let particles = [];
    let assembleStart = 0;
    let assembleDone = null;
    let ripples = [];
    let alertAt = -ALERT_MS;
    let pulseAt = -PULSE_MS;
    let subject = null;
    let subjectAt = 0;
    let mask = null;
    const focus = createTween();
    let lights = createLights(0);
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
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.round(w * dpr);
        canvas.height = Math.round(h * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        build();
        mask = null;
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

    const glow = (x, y, radius, rgb, alpha) => {
        const gradient = ctx.createRadialGradient(x, y, 0, x, y, radius);
        gradient.addColorStop(0, rgba(rgb, alpha));
        gradient.addColorStop(1, rgba(rgb, 0));
        dot(x, y, radius, gradient);
    };

    /** Onde a marca está, em coordenadas do canvas. */
    const place = () => {
        const origin = canvas.getBoundingClientRect();
        const box = subject.element.getBoundingClientRect();

        return { x: box.left - origin.left, y: box.top - origin.top, w: box.width, h: box.height };
    };

    /** Halo atrás da marca, pulsando devagar no modo foco; um pulso único ao mostrar/ocultar a senha. */
    function drawHalo(now, box, f) {
        const pulse = Math.min(1, (now - pulseAt) / PULSE_MS);
        const strength = f + (pulse < 1 ? Math.sin(pulse * Math.PI) * 0.6 : 0);
        if (strength <= 0.001) {
            return;
        }
        const beat = Math.sin((now / HALO_MS) * Math.PI * 2);
        const radius = Math.max(box.w, box.h) * (0.68 + beat * 0.02);
        glow(box.x + box.w / 2, box.y + box.h / 2, radius, colors.halo, strength * (0.24 + beat * 0.05));
    }

    /** Tira do que já foi desenhado o contorno da marca: constelação e halo ficam «atrás» dela. */
    function punch(now, box) {
        const w = Math.round(box.w);
        const h = Math.round(box.h);
        if (!w || !h) {
            return;
        }
        if (!mask || mask.w !== w || mask.h !== h) {
            const image = document.createElement('canvas');
            image.width = Math.round(w * dpr);
            image.height = Math.round(h * dpr);
            const paint = image.getContext('2d');
            paint.scale(image.width / w, image.height / h);
            subject.shape(paint, w, h);
            mask = { image, w, h };
        }
        ctx.save();
        ctx.globalCompositeOperation = 'destination-out';
        // Acompanha o aparecimento da marca, para nada sumir antes dela.
        ctx.globalAlpha = still ? 1 : smooth((now - subjectAt) / PUNCH_MS);
        ctx.drawImage(mask.image, box.x, box.y, box.w, box.h);
        ctx.restore();
    }

    /** Sobre a marca: nós um pouco mais claros e as luzes das teclas correndo pelas linhas. */
    function drawOnSubject(now, box, f) {
        if (!subject.wings || f <= 0.001) {
            return;
        }
        const { nodes: points, segments, viewBox, stroke } = subject.wings;
        const toCanvas = ([x, y]) => [box.x + (x / viewBox[0]) * box.w, box.y + (y / viewBox[1]) * box.h];
        const lineWidth = (stroke * box.w) / viewBox[0];

        for (const point of points) {
            const [x, y] = toCanvas(point);
            glow(x, y, lineWidth * 2.6, colors.halo, 0.32 * f);
        }

        ctx.lineCap = 'round';
        for (const light of lights.active(now)) {
            const path = segments[light.segment];
            const head = smooth(light.progress);
            const fade = Math.min(1, (1 - light.progress) * 3) * f;
            const along = (t) => toCanvas(pointAlong(path, light.backwards ? 1 - t : t));

            let previous = along(Math.max(0, head - 0.45));
            for (let i = 1; i <= 8; i++) {
                const next = along(Math.max(0, head - 0.45 + (0.45 * i) / 8));
                line(previous[0], previous[1], next[0], next[1], rgba(colors.halo, (i / 8) * fade), lineWidth);
                previous = next;
            }
            glow(previous[0], previous[1], lineWidth * 3.2, colors.halo, 0.9 * fade);
            dot(previous[0], previous[1], lineWidth * 0.45, rgba(WHITE, fade));
        }
        ctx.lineCap = 'butt';
    }

    function draw(now) {
        ctx.clearRect(0, 0, width, height);

        const f = focus.at(now);
        const speed = 1 - (1 - FOCUS_SPEED) * f;
        const opacity = 1 - (1 - FOCUS_OPACITY) * f;
        const box = subject ? place() : null;
        // Com movimento reduzido só a opacidade muda: sem respiro, halo ou luzes.
        const area = box && !still && f > 0.001
            ? { x: box.x + box.w / 2, y: box.y + box.h / 2, rx: box.w * 0.62, ry: box.h * 0.58 }
            : null;
        const clear = (x, y) => (area ? 1 - f * (1 - breathingRoom(x, y, area)) : 1);
        const alert = Math.max(0, 1 - (now - alertAt) / ALERT_MS);
        const lineRgb = alert ? mix(colors.line, ALERT_RGB, alert) : colors.line;
        const nodeRgb = alert ? mix(colors.node, ALERT_RGB, alert) : colors.node;
        ripples = ripples.filter((r) => now - r.at < RIPPLE_MS);

        pointer.px += (pointer.tx - pointer.px) * 0.05 * speed;
        pointer.py += (pointer.ty - pointer.py) * 0.05 * speed;

        const at = nodes.map((p) => {
            if (!still) {
                p.x += p.vx * speed;
                p.y += p.vy * speed;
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
                    const alpha = (0.24 + near * 0.6 + alert * 0.2) * (1 - d / LINK);
                    const room = clear((a.x + b.x) / 2, (a.y + b.y) / 2);
                    line(a.x, a.y, b.x, b.y, rgba(lineRgb, alpha * opacity * room), 0.8 + near);
                }
            }
            const room = clear(a.x, a.y);
            if (a.near) {
                line(a.x, a.y, pointer.x, pointer.y, rgba(lineRgb, a.near * 0.55 * opacity * room), 1);
            }
            const alpha = 0.35 + a.depth * 0.3 + a.near * 0.3;
            dot(a.x, a.y, a.r + a.near * 1.6, rgba(a.near > 0.25 ? WHITE : nodeRgb, alpha * opacity * room));
        }

        if (particles.length) {
            drawParticles(now);
        }

        if (box) {
            if (!still) {
                drawHalo(now, box, f);
            }
            punch(now, box);
            if (!still) {
                drawOnSubject(now, box, f);
            }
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
        /**
         * A marca no palco: `element` na tela, `shape(ctx, largura, altura)` desenha o contorno dela e `wings`
         * (opcional) traz os trilhos das luzes.
         */
        setSubject(next) {
            subject = next;
            subjectAt = performance.now();
            mask = null;
            lights = createLights(next.wings?.segments.length ?? 0);
            if (still) {
                draw(subjectAt);
            }
        },
        /** Modo foco (campo de senha). */
        setFocus(on) {
            const now = performance.now();
            if (still) {
                focus.jump(on ? 1 : 0);
                draw(now);

                return;
            }
            focus.set(on ? 1 : 0, now);
        },
        /** Uma tecla no campo de senha; `backwards` quando apagou. */
        type(backwards) {
            if (!still && subject?.wings) {
                lights.press(performance.now(), backwards);
            }
        },
        pulse() {
            if (!still) {
                pulseAt = performance.now();
            }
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
