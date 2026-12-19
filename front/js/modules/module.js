import apiHelper from "../api/index.js";

export default class Module {
    routes = [];
    name = "AnonymousModule";
    displayName = "Anonymous";
    description = "";
    entrypoint = null;
    endpoint = "";
    api = null;

    /**
     * @param {string} [name="AnonymousModule"] - Nom technique du module.
     * @param {object} [options={}] - Paramètres optionnels d'affichage et de navigation.
     * @param {string|null} [options.displayName=null] - Nom d'affichage du module (par défaut dérivé de `name`).
     * @param {string} [options.description=""] - Description du module affichée sur la page d'accueil.
     * @param {string|null} [options.entrypoint=null] - Route d'entrée du module (ex: "/acteurs").
     */
    constructor(name = "AnonymousModule", options = {}) {
        this.name = name;
        this.endpoint = name.toLowerCase().replace(/module$/, "");

        const {
            displayName = null,
            description = "",
            entrypoint = null,
        } = (options && typeof options === "object") ? options : {};

        this.displayName = (typeof displayName === "string" && displayName.trim() !== "")
            ? displayName.trim()
            : (name.replace(/Module$/i, "") || name);

        this.description = typeof description === "string"
            ? description.trim()
            : "";

        this.entrypoint = Module.normalizeEntrypoint(entrypoint);

        this.defineApi();
    }

    static normalizeEntrypoint(entrypoint) {
        const raw = typeof entrypoint === "string"
            ? entrypoint.trim()
            : (entrypoint && typeof entrypoint === "object" && typeof entrypoint.path === "string"
                ? entrypoint.path.trim()
                : "");

        if (!raw) return null;
        if (raw.startsWith("/") || /^https?:\/\//i.test(raw)) return raw;
        return `/${raw}`;
    }

    defineApi(customMethods = {}, endpoint = null) {
        const ep = endpoint || this.endpoint;
        this.api = apiHelper.createModuleApi(ep, customMethods);
        apiHelper.registerModule(ep, this.api);
        return this.api;
    }
}
