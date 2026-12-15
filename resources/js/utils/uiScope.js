/** Telas com a identidade própria da landing/login ficam fora do design system (`data-ui` no <html>). */
const OUTSIDE = new Set(['Welcome', 'Contato', 'ContratacaoTalentos', 'DiagnosticoComportamental', 'DirecionamentoEstrategico', 'NossosClientes', 'Nr1', 'ParaEmpresas', 'ParaPessoas', 'PoliticaPrivacidade', 'Sobre']);

export const usesDesignSystem = (component) => !OUTSIDE.has(component) && !String(component).startsWith('Auth/');
