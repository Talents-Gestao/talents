/**
 * Nós e linhas das asas da borboleta, em coordenadas do viewBox de public/brands/talents/borboleta.svg
 * (1056 × 1584). Só servem de trilho para as luzes e o brilho do modo foco: o desenho é sempre o path original.
 */
const NODES = {
    A: [336, 101],
    B: [212, 410],
    C: [496, 393],
    D: [655, 307],
    E: [180, 690],
    F: [354, 688],
    G: [420, 575],
    H: [657, 674],
    I: [540, 776],
    J: [837, 583],
    K: [797, 675],
    L: [845, 950],
    M: [268, 914],
    N: [438, 891],
    P: [657, 466],
    Q: [424, 991],
    R: [462, 1013],
    S: [200, 996],
    T: [571, 1092],
    U: [353, 1128],
    V: [75, 1152],
    W: [90, 1354],
    X: [227, 1502],
    Y: [280, 1341],
    Z: [388, 1451],
    a: [515, 1446],
    b: [562, 1262],
    c: [440, 1262],
    d: [536, 1297],
};

const EDGES = [
    'AB', 'AC', 'AD', 'CD', 'DJ', 'DPK', 'CP', 'BC', 'BE', 'BF', 'BG', 'CG', 'CH', 'GF', 'GH', 'EF', 'FI', 'IL',
    'HL', 'EM', 'EN', 'FN', 'MN', 'NL', 'JL', 'JK', 'KL', 'MQ', 'SQ', 'SR', 'QL', 'RL', 'RT', 'TL', 'SV', 'SU',
    'VU', 'VW', 'UW', 'UY', 'UT', 'Tb', 'TcZ', 'cY', 'YZ', 'WY', 'WX', 'YX', 'XZ', 'Zdb', 'da', 'Za', 'bL',
];

/** Cada trecho é uma lista de pontos, de um nó ao seguinte (alguns com uma dobra no meio). */
export const WING_SEGMENTS = EDGES.map((edge) => [...edge].map((key) => NODES[key]));

/** Pontas e cruzamentos que ganham brilho (sem as dobras intermediárias). */
export const WING_NODES = Object.entries(NODES)
    .filter(([key]) => !'Pcd'.includes(key))
    .map(([, point]) => point);
