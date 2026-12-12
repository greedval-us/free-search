import type { HttpMethod, RetryPolicy } from './types';

type RuntimeConfig = NonNullable<Window['__OSINT_FRONTEND_CONFIG__']>;
type RuntimePolicy = NonNullable<RuntimeConfig['apiRetry']>['default'];

const fromRuntimePolicy = (policy: RuntimePolicy): RetryPolicy => ({
    attempts: policy?.attempts,
    baseDelayMs: policy?.base_delay_ms,
    maxDelayMs: policy?.max_delay_ms,
    retryOnStatuses: policy?.retry_on_statuses,
    retryOnNetworkError: policy?.retry_on_network_error,
});

const config = () =>
    typeof window === 'undefined'
        ? undefined
        : window.__OSINT_FRONTEND_CONFIG__;

function requestPath(url: string): string | null {
    try {
        const base =
            typeof window === 'undefined'
                ? undefined
                : window.location.href || window.location.origin;

        return (
            decodeURIComponent(new URL(url, base).pathname).replace(
                /\/+$/,
                ''
            ) || '/'
        );
    } catch {
        return null;
    }
}

const matchesPath = (pathname: string, rule: string) =>
    rule.endsWith('/')
        ? pathname.startsWith(rule) || pathname === rule.slice(0, -1)
        : pathname === rule;

export const resolveEndpointRetryPolicy = (
    url: string,
    method: HttpMethod
): RetryPolicy | undefined => {
    const path = requestPath(url);
    const rules = config()?.apiRetry?.endpoint_rules;

    if (!path || !Array.isArray(rules)) {
        return undefined;
    }

    const match = rules.find(
        (rule) =>
            typeof rule.path === 'string' &&
            matchesPath(path, rule.path) &&
            (!rule.methods || rule.methods.includes(method))
    );

    return match?.policy ? fromRuntimePolicy(match.policy) : undefined;
};

export function resolveRetryPolicy(
    url: string,
    method: HttpMethod,
    override?: RetryPolicy
): RetryPolicy {
    const runtime = config();
    const path = requestPath(url);
    const quotaPaths = runtime?.quotaPaths;

    // A lost response may already have consumed quota, even for a GET.
    if (
        !path ||
        !Array.isArray(quotaPaths) ||
        !quotaPaths.length ||
        quotaPaths.some(
            (rule) => typeof rule !== 'string' || matchesPath(path, rule)
        )
    ) {
        return { attempts: 0 };
    }

    const endpoint = resolveEndpointRetryPolicy(url, method);
    const defaults = fromRuntimePolicy(runtime?.apiRetry?.default);

    // Writes require an explicit retry budget.
    return {
        attempts:
            override?.attempts ??
            endpoint?.attempts ??
            (method === 'GET' ? defaults.attempts : 0),
        baseDelayMs:
            override?.baseDelayMs ??
            endpoint?.baseDelayMs ??
            defaults.baseDelayMs,
        maxDelayMs:
            override?.maxDelayMs ?? endpoint?.maxDelayMs ?? defaults.maxDelayMs,
        retryOnStatuses:
            override?.retryOnStatuses ??
            endpoint?.retryOnStatuses ??
            defaults.retryOnStatuses,
        retryOnNetworkError:
            override?.retryOnNetworkError ??
            endpoint?.retryOnNetworkError ??
            defaults.retryOnNetworkError,
    };
}
