/**
 * Regras puras do modo foco do palco (campo de senha): a transição, o «respiro» em volta da marca e as luzes que
 * percorrem as linhas das asas a cada tecla. Testadas em tests/JavaScript/auth-focus.test.mjs.
 */

export const FOCUS_MS = 500;
export const LIGHT_MS = 350;
export const MAX_LIGHTS = 3;
/** No foco: a constelação fica com 35% da opacidade e os nós com 30% da velocidade. */
export const FOCUS_OPACITY = 0.35;
export const FOCUS_SPEED = 0.3;

export const smooth = (t) => {
    const x = Math.min(1, Math.max(0, t));

    return x * x * (3 - 2 * x);
};

/** Valor que caminha até o alvo; mudar o alvo no meio parte do valor atual, sem salto. */
export function createTween(duration = FOCUS_MS) {
    let from = 0;
    let to = 0;
    let start = 0;

    const at = (now) => from + (to - from) * smooth((now - start) / duration);

    return {
        at,
        set(target, now) {
            if (target !== to) {
                from = at(now);
                to = target;
                start = now;
            }
        },
        jump(target) {
            from = to = target;
        },
    };
}

/**
 * Quanto sobra da constelação num ponto perto da marca: 0 junto dela, 1 longe. `area` é a elipse em volta dela.
 */
export function breathingRoom(x, y, area) {
    const distance = Math.hypot((x - area.x) / area.rx, (y - area.y) / area.ry);

    return smooth((distance - 0.8) / 0.55);
}

/**
 * Luzes das teclas. Cada tecla acende um trecho ainda não usado há pouco; apagar refaz os trechos ao contrário,
 * do último para o primeiro. No máximo MAX_LIGHTS ao mesmo tempo.
 */
export function createLights(segmentCount, random = Math.random) {
    let lights = [];
    const history = [];

    const prune = (now) => {
        lights = lights.filter((light) => now - light.at < LIGHT_MS);
    };

    const pick = () => {
        const recent = history.slice(-8);
        const free = Array.from({ length: segmentCount }, (_, i) => i).filter((i) => !recent.includes(i));

        return free[Math.floor(random() * free.length)] ?? 0;
    };

    return {
        press(now, backwards = false) {
            const segment = backwards ? (history.pop() ?? pick()) : pick();
            if (!backwards) {
                history.push(segment);
                history.splice(0, history.length - 64);
            }
            prune(now);
            if (lights.length < MAX_LIGHTS) {
                lights.push({ segment, backwards, at: now });
            }
        },
        active(now) {
            prune(now);

            return lights.map((light) => ({ ...light, progress: (now - light.at) / LIGHT_MS }));
        },
        clear() {
            lights = [];
        },
    };
}

/** Ponto a `t` (0 a 1) do comprimento de uma linha quebrada. */
export function pointAlong(points, t) {
    const lengths = points.slice(1).map(([x, y], i) => Math.hypot(x - points[i][0], y - points[i][1]));
    let left = Math.min(1, Math.max(0, t)) * lengths.reduce((sum, length) => sum + length, 0);

    for (let i = 0; i < lengths.length; i++) {
        if (left <= lengths[i] || i === lengths.length - 1) {
            const k = lengths[i] ? left / lengths[i] : 0;

            return [
                points[i][0] + (points[i + 1][0] - points[i][0]) * k,
                points[i][1] + (points[i + 1][1] - points[i][1]) * k,
            ];
        }
        left -= lengths[i];
    }

    return points[0];
}
