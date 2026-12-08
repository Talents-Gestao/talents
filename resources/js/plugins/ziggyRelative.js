import { route as ziggyRoute } from '../../../vendor/tightenco/ziggy';
import { restoreZiggyBase } from '../utils/tenantPath.js';

/** Ziggy relativo, com o prefixo do inquilino ("/passeg") devolvido ao caminho. */
function relativeWithBase(name, params, absolute, config) {
    return restoreZiggyBase(ziggyRoute(name, params, absolute, config), name, absolute, config);
}

/**
 * Ziggy com URLs relativas por padrão — evita links quebrados quando APP_URL
 * não coincide com a porta/origem do browser (ex.: localhost:8080 em Docker).
 */
export function route(name, params, absolute = false, config) {
    return relativeWithBase(name, params, absolute, config);
}

/**
 * Plugin Vue do `route()` nos templates. No navegador a lista de rotas vem do `@routes` do
 * Blade (global `Ziggy`); no SSR (Node) não há esse global e a lista é passada em `config`.
 */
export function createZiggyRelativeVue(config) {
    const boundRoute = (name, params, absolute = false, routeConfig = config) =>
        relativeWithBase(name, params, absolute, routeConfig);

    return {
        install(app) {
            app.config.globalProperties.route = boundRoute;
            app.provide('route', boundRoute);
        },
    };
}

export const ZiggyRelativeVue = createZiggyRelativeVue(undefined);
