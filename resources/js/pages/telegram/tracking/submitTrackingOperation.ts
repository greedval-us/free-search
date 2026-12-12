import { ApiError } from '@/lib/api';
import type { RequestOptions } from '@/lib/api';
import { sleep } from '@/lib/api/retry';

type Accepted = { status_url: string; timeout_seconds: number };
type Request = <T>(url: string, options?: RequestOptions) => Promise<T>;
const POLL_DELAY_MS = 2_000;

export const submitTrackingOperation = async <T extends object>(
    request: Request,
    url: string,
    body: unknown,
    signal: AbortSignal,
    timeoutMessage: string
): Promise<T> => {
    const accepted = await request<T | Accepted>(url, { method: 'POST', body });

    if (!('status_url' in accepted)) {
        return accepted;
    }

    const timeout = new AbortController();
    const timeoutMs = accepted.timeout_seconds * 1000;
    const timer = setTimeout(() => timeout.abort(), timeoutMs);
    const polling = AbortSignal.any([signal, timeout.signal]);
    const retry = {
        attempts: Math.ceil(timeoutMs / POLL_DELAY_MS),
        baseDelayMs: POLL_DELAY_MS,
        maxDelayMs: POLL_DELAY_MS,
    };

    try {
        // Poll only the status URL. A slow validation must never replay the POST.
        for (;;) {
            await sleep(POLL_DELAY_MS, polling);
            const result = await request<T | { pending: true }>(
                accepted.status_url,
                { signal: polling, retry }
            );

            if (!('pending' in result)) {
                return result;
            }
        }
    } catch (error) {
        if (timeout.signal.aborted) {
            throw new ApiError({ ok: false, message: timeoutMessage });
        }

        throw error;
    } finally {
        clearTimeout(timer);
    }
};
