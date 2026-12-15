import {
    CheckCircleIcon,
    ExclamationTriangleIcon,
    InformationCircleIcon,
    MinusCircleIcon,
    XCircleIcon,
} from '@heroicons/vue/20/solid';

/** Todo estado tem cor e ícone: nunca só cor. */
export const UI_TONES = {
    neutral: { class: 'ui-tone-neutral', icon: MinusCircleIcon },
    success: { class: 'ui-tone-success', icon: CheckCircleIcon },
    warning: { class: 'ui-tone-warning', icon: ExclamationTriangleIcon },
    danger: { class: 'ui-tone-danger', icon: XCircleIcon },
    info: { class: 'ui-tone-info', icon: InformationCircleIcon },
};
