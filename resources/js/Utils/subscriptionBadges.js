const PLAN_BADGES = {
    premium: { label: 'Premium', variant: 'accent' },
    trial: { label: 'Trial', variant: 'info' },
    free: { label: 'Free', variant: 'secondary' },
    expired: { label: 'Kadaluwarsa', variant: 'danger' },
};

function matchPlanKey(text) {
    const normalized = String(text || '').toLowerCase();
    if (!normalized) return null;
    if (normalized.includes('kadaluwarsa') || normalized.includes('kedaluwarsa') || normalized.includes('berakhir') || normalized === 'expired') {
        return 'expired';
    }
    if (normalized.includes('trial')) {
        return 'trial';
    }
    if (normalized.includes('free')) {
        return 'free';
    }
    if (normalized.includes('premium') || normalized === 'active') {
        return 'premium';
    }
    return null;
}

/**
 * Badge for a transaction's PAKET LANGGANAN column.
 */
export function getTransactionPlanBadge(tx) {
    if (!tx) {
        return { label: '-', variant: 'secondary' };
    }

    const key = matchPlanKey(tx.plan_name) || (tx.type === 'trial' ? 'trial' : null);
    if (key && PLAN_BADGES[key]) {
        return PLAN_BADGES[key];
    }

    return { label: tx.plan_name || '-', variant: 'secondary' };
}

/**
 * Badge for a company's subscription_summary status.
 */
export function getSubscriptionPlanBadge(summary) {
    if (!summary) {
        return { label: 'Belum Diatur', variant: 'secondary' };
    }

    const key = matchPlanKey(summary.status) || matchPlanKey(summary.plan_name);
    if (key && PLAN_BADGES[key]) {
        return PLAN_BADGES[key];
    }

    return { label: summary.plan_name || 'Belum Diatur', variant: 'secondary' };
}
