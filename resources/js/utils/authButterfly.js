/**
 * Anatomia e movimento da borboleta do palco (vista lateral: asas à esquerda da dobradiça, corpo à direita).
 * Coordenadas no viewBox de public/brands/talents/borboleta.svg (1056 × 1584).
 *
 * O corpo e as antenas são o path original, recortado por BODY_CLIP e nunca transformado. As asas são os nós e
 * as linhas do mesmo desenho: fechar gira cada uma em 3D na dobradiça, recalculando só as posições, para a
 * espessura dos traços e o tamanho dos nós não mudarem.
 */

export const HINGE = { x: 845, y: 950 };

export const LINE_WIDTH = 19;

export const BODY_CLIP =
    '920,480 1056,480 1056,1400 690,1400 690,1340 735,1240 800,1145 806,1080 822,1030 840,975 868,945 898,925 915,880';

/** Nó: [x, y, raio, raio do miolo lilás, raio do vão entre o anel e o miolo]. Raio 0 = só emenda de linhas. */
export const WINGS = {
    upper: {
        nodes: {
            A: [336, 101, 68, 49],
            B: [212, 410, 52],
            C: [496, 393, 32, 18],
            D: [655, 307, 34, 19],
            E: [180, 690, 42, 22],
            F: [354, 688, 27],
            G: [420, 575, 24],
            H: [657, 674, 34, 19],
            I: [540, 776, 24],
            J: [837, 583, 20],
            K: [797, 675, 22],
            M: [268, 914, 10],
            N: [438, 891, 9],
            P: [657, 466, 0],
            L: [845, 950, 36],
        },
        edges: [
            'AB', 'AC', 'AD', 'CD', 'DJ', 'DPK', 'CP', 'BC', 'BE', 'BF', 'BG', 'CG', 'CH', 'GF', 'GH',
            'EF', 'FI', 'IL', 'HL', 'EM', 'EN', 'FN', 'MN', 'NL', 'JL', 'JK', 'KL',
        ],
    },
    lower: {
        nodes: {
            S: [200, 996, 39, 0, 20],
            Q: [424, 991, 17],
            R: [462, 1013, 19],
            T: [571, 1092, 25],
            U: [353, 1128, 56, 31, 42],
            V: [75, 1152, 39, 16, 25],
            W: [90, 1354, 32],
            X: [227, 1502, 45, 28],
            Y: [280, 1341, 34],
            Z: [388, 1451, 29],
            a: [515, 1446, 30],
            b: [562, 1262, 28],
            c: [440, 1262, 0],
            d: [536, 1297, 0],
            M: [268, 914, 0],
            L: [845, 950, 0],
        },
        edges: [
            'MQ', 'SQ', 'SR', 'QL', 'RL', 'RT', 'TL', 'SV', 'SU', 'VU', 'VW', 'UW', 'UY', 'UT', 'Tb', 'TcZ',
            'cY', 'YZ', 'WY', 'WX', 'YX', 'XZ', 'Zdb', 'da', 'Za', 'bL',
        ],
    },
};

const radians = (degrees) => (degrees * Math.PI) / 180;

/** Ângulo (graus) de cada asa em cada estado; 0 = aberta. Espiando: a superior volta 40% do caminho. */
export const POSES = {
    open: { upper: 0, lower: 0 },
    closed: { upper: 78, lower: 76 },
    peek: { upper: 78 * 0.6, lower: 76 },
};

export const DURATION = 450;
/** Atraso da asa inferior, para as duas não se moverem como uma peça só. */
export const LAG = 60;
export const BREATH_MS = 5000;
export const BREATH_DEGREES = 22;

const FOCAL = 6500;

/** Gira o ponto em torno do eixo vertical da dobradiça, com perspectiva. */
export function project([x, y], degrees) {
    if (!degrees) {
        return [x, y];
    }
    const angle = radians(degrees);
    const depth = (HINGE.x - x) * Math.sin(angle);
    const scale = FOCAL / (FOCAL - depth);

    return [HINGE.x + (x - HINGE.x) * Math.cos(angle) * scale, HINGE.y + (y - HINGE.y) * scale];
}

/** cubic-bezier(.4, 0, .2, 1) */
export function ease(progress) {
    if (progress <= 0) {
        return 0;
    }
    if (progress >= 1) {
        return 1;
    }
    const curve = (t, a, b) => 3 * a * t * (1 - t) ** 2 + 3 * b * t ** 2 * (1 - t) + t ** 3;
    let low = 0;
    let high = 1;
    for (let i = 0; i < 24; i++) {
        const middle = (low + high) / 2;
        if (curve(middle, 0.4, 0.2) < progress) {
            low = middle;
        } else {
            high = middle;
        }
    }

    return curve((low + high) / 2, 0, 1);
}

const tween = () => ({ from: 0, to: 0, start: 0 });

const valueAt = (wing, now) => wing.from + (wing.to - wing.from) * ease((now - wing.start) / DURATION);

/**
 * Ângulos das asas no tempo. Mudar de estado no meio do caminho parte do ângulo atual; repetir o mesmo estado
 * não reinicia nada; a respiração só corre com as asas abertas e paradas, e começa do zero.
 */
export function createFlap(startedAt = 0) {
    const wings = { upper: tween(), lower: tween() };
    let pose = 'open';
    // Nasce aberta e parada: a respiração conta a partir daqui.
    let changedAt = startedAt - DURATION - LAG;

    const restingAt = () => changedAt + DURATION + LAG;

    const at = (now) => {
        if (pose === 'open' && now >= restingAt()) {
            const elapsed = now - restingAt();
            const breath = (lag) =>
                (BREATH_DEGREES * (1 - Math.cos((2 * Math.PI * Math.max(0, elapsed - lag)) / BREATH_MS))) / 2;

            return { upper: breath(0), lower: breath(180) };
        }

        return { upper: valueAt(wings.upper, now), lower: valueAt(wings.lower, now) };
    };

    return {
        at,
        set(next, now) {
            if (next === pose) {
                return;
            }
            const current = at(now);
            pose = next;
            changedAt = now;
            for (const [name, lag] of [['upper', 0], ['lower', LAG]]) {
                wings[name] = { from: current[name], to: POSES[next][name], start: now + lag };
            }
        },
    };
}
