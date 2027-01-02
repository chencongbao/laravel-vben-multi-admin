export type PanelApi = <T>(
    path: string,
    body?: object,
    signal?: AbortSignal,
) => Promise<T>;
export function accessDenied(e: unknown) {
    return (
        e instanceof Object &&
        'status' in e &&
        [401, 403, 423].includes(Number(e.status))
    );
}
export function createLatestRead(api: PanelApi) {
    let active: AbortController | undefined;
    function cancel() {
        active?.abort();
        active = undefined;
    }
    function begin() {
        cancel();
        const controller = new AbortController();
        active = controller;
        return {
            current: () => controller === active,
            get: <T>(path: string) =>
                api<T>(path, undefined, controller.signal),
        };
    }
    return { begin, cancel };
}
