declare module "virtual:panel-workspace" {
    const workspace: import("vue").Component | undefined;
    export default workspace;
}

declare module "virtual:panel-locales" {
    const messages: Record<
        string,
        Record<"menu" | "business" | "permissions", Record<string, string>>
    >;
    export default messages;
}
