export async function reloadWhenSandboxPlanMatches(plan, csrf, minimumStorageGB = 0) {
    const request = new AbortController();
    const timeout = window.setTimeout(() => request.abort(), 15000);
    try {
        while (!request.signal.aborted) {
            try {
                const response = await fetch('/sandbox-billing/?activation=1', {
                    headers: { 'X-CSRF-Token': csrf },
                    cache: 'no-store',
                    signal: request.signal,
                });
                if (response.status === 403 || response.status === 404) break;
                if (response.ok) {
                    const entitlement = await response.json();
                    if (entitlement.plan === plan && (entitlement.storageGB ?? 0) >= minimumStorageGB && !request.signal.aborted) {
                        window.location.reload();
                        return true;
                    }
                }
            } catch {
                // Retry transient status failures within the same deadline.
            }
            if (!request.signal.aborted) {
                await new Promise(resolve => window.setTimeout(resolve, 1000));
            }
        }
        return false;
    } finally {
        window.clearTimeout(timeout);
    }
}
