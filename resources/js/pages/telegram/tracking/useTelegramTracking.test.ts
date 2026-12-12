import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import type * as Vue from 'vue';
import { ApiError } from '@/lib/api';
import type * as Api from '@/lib/api';
import { apiRequestOrThrow } from '@/lib/api/client';
import type { TrackingTask } from './types';
import { useTelegramTracking } from './useTelegramTracking';

const hooks = vi.hoisted(() => ({
    mounted: [] as (() => void)[],
    unmounted: [] as (() => void)[],
    request: vi.fn(),
}));

vi.mock('vue', async (original) => ({
    ...(await original<typeof Vue>()),
    onMounted: (callback: () => void) => hooks.mounted.push(callback),
    onBeforeUnmount: (callback: () => void) => hooks.unmounted.push(callback),
}));
vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({ t: (key: string) => key, locale: { value: 'ru' } }),
}));
vi.mock('@/lib/api', async (original) => ({
    ...(await original<typeof Api>()),
    apiRequestOrThrow: hooks.request,
}));

const task: TrackingTask = {
    id: 1,
    name: 'Tracking',
    mode: 'keyword',
    query: 'test',
    status: 'active',
    pause_reason: null,
    notify_bot: false,
    started_at: '2026-09-10T00:00:00Z',
    expires_at: '2026-10-10T00:00:00Z',
    purge_at: null,
    messages_count: 0,
    can_renew: false,
    sources: [],
};
const listing = {
    items: [task],
    has_more: false,
    limit: 1,
    active_count: 1,
    remaining: 0,
};

const mockValidationFetch = (timeoutSeconds = 120) => {
    hooks.request.mockImplementation(apiRequestOrThrow);
    vi.stubGlobal('window', {
        location: { origin: 'https://free-search.test' },
        __OSINT_FRONTEND_CONFIG__: { quotaPaths: ['/telegram/parser/start'] },
    });
    const fetchMock = vi.fn<typeof fetch>().mockResolvedValueOnce(
        Response.json(
            {
                ok: true,
                status_url: '/telegram/tracking/operations/example',
                timeout_seconds: timeoutSeconds,
            },
            { status: 202 }
        )
    );
    vi.stubGlobal('fetch', fetchMock);

    return fetchMock;
};

describe('Telegram tracking state', () => {
    beforeEach(() => {
        hooks.request.mockReset();
        hooks.mounted.length = 0;
        hooks.unmounted.length = 0;
        vi.useFakeTimers();
        vi.stubGlobal('document', {
            querySelector: () => ({ content: 'csrf' }),
            hidden: false,
        });
    });
    afterEach(() => {
        hooks.unmounted.forEach((callback) => callback());
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('restores tasks and disables automatic retries for mutation safety', async () => {
        hooks.request.mockResolvedValue(listing);
        const state = useTelegramTracking();
        await state.refresh();
        expect(state.list.value?.items[0].id).toBe(1);
        expect(hooks.request).toHaveBeenCalledWith(
            '/telegram/tracking',
            expect.objectContaining({
                query: { page: 1, locale: 'ru' },
                retry: { attempts: 0 },
            })
        );
    });

    it('keeps form data and shows field validation errors on failed create', async () => {
        hooks.request.mockRejectedValue(
            new ApiError({
                ok: false,
                message: 'Validation',
                errors: { query: ['Too short'] },
            })
        );
        const state = useTelegramTracking();
        state.form.value.query = 'ab';
        expect(await state.create()).toBeUndefined();
        expect(state.form.value.query).toBe('ab');
        expect(state.error.value).toBe('Too short');
        expect(state.busy.value).toBe(false);
    });

    it('polls status without resending a creation request and selects the result', async () => {
        const status = '/telegram/tracking/operations/example';
        hooks.request
            .mockResolvedValueOnce({ status_url: status, timeout_seconds: 120 })
            .mockResolvedValueOnce({ pending: true })
            .mockResolvedValueOnce({ id: task.id })
            .mockResolvedValueOnce(listing)
            .mockResolvedValueOnce({ items: [], has_more: false });
        const state = useTelegramTracking();
        const pending = state.create();
        await vi.advanceTimersByTimeAsync(2_000);
        expect(state.busy.value).toBe(true);
        expect(hooks.request.mock.calls[0][1].headers.Prefer).toBe(
            'respond-async'
        );
        await vi.advanceTimersByTimeAsync(2_000);
        expect(await pending).toBe(task.id);
        expect(
            hooks.request.mock.calls.slice(1, 3).map(([url]) => url)
        ).toEqual([status, status]);
        expect(
            hooks.request.mock.calls.filter(
                ([, options]) => options.method === 'POST'
            )
        ).toHaveLength(1);
        expect(state.selected.value?.id).toBe(task.id);
        expect(state.notice.value).toBe('telegramTracking.created');
    });

    it('retries only the status GET after network, rate limit and service failures', async () => {
        const fetchMock = mockValidationFetch()
            .mockRejectedValueOnce(new TypeError('Connection lost'))
            .mockResolvedValueOnce(
                Response.json({ ok: false }, { status: 429 })
            )
            .mockResolvedValueOnce(
                Response.json({ ok: false }, { status: 503 })
            )
            .mockResolvedValueOnce(
                Response.json({ ok: true, groups: [{ title: 'Public group' }] })
            );
        const state = useTelegramTracking();
        const pending = state.validateGroups();
        await vi.advanceTimersByTimeAsync(8_000);
        await pending;
        expect(state.error.value).toBe('');
        expect(state.validatedGroups.value).toEqual(['Public group']);
        expect(
            fetchMock.mock.calls.map(([, options]) => options?.method)
        ).toEqual(['POST', 'GET', 'GET', 'GET', 'GET']);
    });

    it('reports a rejected validation immediately without retrying', async () => {
        const fetchMock = mockValidationFetch().mockResolvedValueOnce(
            Response.json(
                { ok: false, message: 'Invalid group' },
                { status: 422 }
            )
        );
        const state = useTelegramTracking();
        const pending = state.validateGroups();
        await vi.advanceTimersByTimeAsync(2_000);
        await pending;
        expect(state.error.value).toBe('Invalid group');
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('stops status retries at the original deadline', async () => {
        const fetchMock = mockValidationFetch(5).mockRejectedValue(
            new TypeError('Offline')
        );
        const state = useTelegramTracking();
        const pending = state.validateGroups();
        await vi.advanceTimersByTimeAsync(10_000);
        await pending;
        expect(state.error.value).toBe('telegramTracking.validationTimeout');
        expect(fetchMock).toHaveBeenCalledTimes(3);
    });

    it('keeps the draft on timeout and cancels later validation polls', async () => {
        hooks.request
            .mockResolvedValueOnce({
                status_url: '/status',
                timeout_seconds: 3,
            })
            .mockResolvedValue({ pending: true });
        const state = useTelegramTracking();
        state.form.value.groups = '@public_group';
        const pending = state.validateGroups();
        await vi.advanceTimersByTimeAsync(6_000);
        await pending;
        expect(state.error.value).toBe('telegramTracking.validationTimeout');
        expect(state.form.value.groups).toBe('@public_group');
        expect(state.busy.value).toBe(false);
        expect(hooks.request).toHaveBeenCalledTimes(2);
    });

    it('cancels the validation wait on unmount without another network call', async () => {
        hooks.request.mockResolvedValue({
            status_url: '/status',
            timeout_seconds: 120,
        });
        const state = useTelegramTracking();
        const pending = state.validateGroups();
        await vi.advanceTimersByTimeAsync(1_000);
        hooks.unmounted.forEach((callback) => callback());
        await pending;
        expect(hooks.request).toHaveBeenCalledTimes(1);
        expect(state.error.value).toBe('');
    });

    it('invalidates group validation after editing the input', async () => {
        hooks.request.mockResolvedValue({
            groups: [{ title: 'Public group' }],
        });
        const state = useTelegramTracking();
        await state.validateGroups();
        expect(state.validatedGroups.value).toEqual(['Public group']);
        state.form.value.groups = '@different_group';
        await nextTick();
        expect(state.validatedGroups.value).toEqual([]);
    });

    it('submits the bound form, resets text fields and selects the created task', async () => {
        hooks.request
            .mockResolvedValueOnce({ id: task.id })
            .mockResolvedValueOnce(listing)
            .mockResolvedValueOnce({ items: [], has_more: false });
        const state = useTelegramTracking();
        state.form.value = {
            name: 'New tracking',
            groups: ' @first_group \r\n\n@second_group ',
            mode: 'user',
            query: '42',
            notify_bot: true,
        };

        expect(await state.create()).toBe(task.id);

        expect(hooks.request).toHaveBeenNthCalledWith(
            1,
            '/telegram/tracking',
            expect.objectContaining({
                method: 'POST',
                body: {
                    name: 'New tracking',
                    groups: ['@first_group', '@second_group'],
                    mode: 'user',
                    query: '42',
                    notify_bot: true,
                },
            })
        );
        expect(state.form.value).toEqual({
            name: '',
            groups: '',
            mode: 'user',
            query: '',
            notify_bot: true,
        });
        expect(state.selected.value?.id).toBe(task.id);
        expect(state.messagePage.value).toBe(1);
    });

    it('keeps the selected message page during a task list refresh', async () => {
        hooks.request
            .mockResolvedValueOnce({ items: [], has_more: true })
            .mockResolvedValueOnce(listing)
            .mockResolvedValueOnce({ items: [], has_more: false });
        const state = useTelegramTracking();

        await state.show(task, 2);
        await state.refresh();

        expect(state.selected.value?.id).toBe(task.id);
        expect(state.messagePage.value).toBe(2);
        expect(state.hasMoreMessages.value).toBe(false);
        expect(hooks.request).toHaveBeenLastCalledWith(
            '/telegram/tracking/1/messages',
            expect.objectContaining({ query: { page: 2, locale: 'ru' } })
        );
    });

    it('clears the detail view and pagination without reopening it on refresh', async () => {
        hooks.request
            .mockResolvedValueOnce({ items: [], has_more: true })
            .mockResolvedValueOnce(listing);
        const state = useTelegramTracking();
        await state.show(task, 2);
        state.clearSelection();
        await state.refresh();

        expect(state.selected.value).toBeNull();
        expect(state.messages.value).toEqual([]);
        expect(state.messagePage.value).toBe(1);
        expect(state.hasMoreMessages.value).toBe(false);
        expect(hooks.request).toHaveBeenCalledTimes(2);
    });

    it('keeps the old selection on a failed switch instead of mixing task and message data', async () => {
        hooks.request
            .mockResolvedValueOnce({ items: [], has_more: true })
            .mockRejectedValueOnce(new Error('Offline'));
        const state = useTelegramTracking();
        await state.show(task, 2);
        await state.show({ ...task, id: 2, name: 'Another task' });

        expect(state.selected.value?.id).toBe(task.id);
        expect(state.messagePage.value).toBe(2);
        expect(state.hasMoreMessages.value).toBe(true);
        expect(state.error.value).toBe('telegramTracking.error');
    });

    it('updates selected task controls even when reloading its messages fails', async () => {
        hooks.request
            .mockResolvedValueOnce({ items: [], has_more: false })
            .mockResolvedValueOnce({
                ...listing,
                items: [{ ...task, status: 'paused' }],
                active_count: 0,
                remaining: 1,
            })
            .mockRejectedValueOnce(new Error('Offline'));
        const state = useTelegramTracking();
        await state.show(task);
        await state.refresh();

        expect(state.selected.value?.status).toBe('paused');
        expect(state.list.value?.remaining).toBe(1);
        expect(state.error.value).toBe('telegramTracking.error');
    });

    it.each([' ', '\t', '\u00a0'])(
        'rejects groups separated by %j before validating or creating',
        async (separator) => {
            const state = useTelegramTracking();
            const input = `@first_group${separator}@second_group`;
            state.form.value.groups = input;

            expect(state.groupsError.value).toBe(
                'telegramTracking.groupsOnePerLine'
            );
            await state.validateGroups();
            await state.create();

            expect(hooks.request).not.toHaveBeenCalled();
            expect(state.form.value.groups).toBe(input);
            expect(state.error.value).toBe('telegramTracking.groupsOnePerLine');
            expect(state.busy.value).toBe(false);
            state.form.value.groups = '@first_group\n@second_group';
            expect(state.groupsError.value).toBe('');
        }
    );

    it.each(['\n', '\r\n', '\r'])(
        'accepts one group per line with %j line endings',
        async (newline) => {
            hooks.request.mockResolvedValue({ groups: [] });
            const state = useTelegramTracking();
            state.form.value.groups = ` @first_group ${newline}${newline} https://t.me/second_group `;

            await state.validateGroups();

            expect(state.groupsError.value).toBe('');
            expect(hooks.request).toHaveBeenCalledWith(
                '/telegram/tracking/validate',
                expect.objectContaining({
                    method: 'POST',
                    body: {
                        groups: ['@first_group', 'https://t.me/second_group'],
                    },
                })
            );
        }
    );

    it('ignores validation results for groups edited while the request was pending', async () => {
        let finish!: (value: unknown) => void;
        hooks.request.mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    finish = resolve;
                })
        );
        const state = useTelegramTracking();
        state.form.value.groups = '@first_group';
        const pending = state.validateGroups();
        state.form.value.groups = '@second_group';
        await nextTick();
        finish({ groups: [{ title: 'First group' }] });
        await pending;

        expect(state.validatedGroups.value).toEqual([]);
    });

    it('does not submit the same action twice while a request is pending', async () => {
        let finish!: (value: unknown) => void;
        hooks.request.mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    finish = resolve;
                })
        );
        hooks.request.mockResolvedValue(listing);
        const state = useTelegramTracking();
        const pending = state.change(task, 'pause');
        await state.change(task, 'pause');
        expect(hooks.request).toHaveBeenCalledTimes(1);
        finish({});
        await pending;
        expect(hooks.request).toHaveBeenCalledTimes(2);
    });
});
