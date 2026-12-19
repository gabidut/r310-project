import Route from "./route.js";
import apiHelper from "../api/index.js";
import {moduleLoader, modulesReady} from "../modules/module_loader.js";

const app = document.getElementById("app");
const ROOT_PATH = new URL("../../", import.meta.url).pathname.replace(/\/$/, "");

document.addEventListener("DOMContentLoaded", async () => {
    const authApi = window.apiHelper || apiHelper;
    await Promise.all([
        modulesReady,
        authApi?.checkSession?.(),
    ]);

    const router = new Router();
    window.router = router;

    router.addRoute(new Route("/", `${ROOT_PATH}/views/main.html`.replace(/\/+/g, "/"), ["navbar"]));
    router.addRoute(new Route("/login", `${ROOT_PATH}/views/login.html`.replace(/\/+/g, "/"), ["navbar"]));
    router.addRoute(new Route("/profil", `${ROOT_PATH}/views/profil.html`.replace(/\/+/g, "/"), ["navbar"]));

    for (const route of moduleLoader.getAllRoutes()) {
        router.addRoute(route);
    }

    await router.setupEventListeners();
});
class Router {
    static PUBLIC_PATHS = new Set(["/", "/login", "/404"]);

    /**
     * @type {Route[]}
     */
    routes = [];

    _navigationId = 0;

    constructor() {}

    getCurrentUser() {
        const authApi = window.apiHelper || apiHelper;
        return authApi?.getUser?.() || null;
    }

    isAuthenticated() {
        return Boolean(this.getCurrentUser());
    }

    isPublicPath(path) {
        return Router.PUBLIC_PATHS.has(path);
    }

    hasRequiredRoles(user, requiredRoles = []) {
        if (!Array.isArray(requiredRoles) || requiredRoles.length === 0) {
            return true;
        }
        if (!user) return false;

        const userRoles = Array.isArray(user.roles) ? user.roles : [];
        const normalizedUserRoles = new Set();

        for (const role of userRoles) {
            if (role && typeof role === "object") {
                if (role.ROL_ID !== undefined && role.ROL_ID !== null) {
                    normalizedUserRoles.add(String(role.ROL_ID).trim().toLowerCase());
                }
                if (role.ROL_LIBELLE) {
                    normalizedUserRoles.add(String(role.ROL_LIBELLE).trim().toLowerCase());
                }
            } else if (role !== undefined && role !== null) {
                normalizedUserRoles.add(String(role).trim().toLowerCase());
            }
        }

        return requiredRoles.some((req) =>
            normalizedUserRoles.has(String(req).trim().toLowerCase())
        );
    }

    getSafeRedirectTarget(search = window.location.search) {
        const params = new URLSearchParams(search);
        const raw = params.get("redirect");
        if (!raw) return "/";

        const trimmed = raw.trim();
        if (!trimmed.startsWith("/") || trimmed.startsWith("//")) {
            return "/";
        }

        try {
            const parsed = new URL(trimmed, window.location.origin);
            if (parsed.origin !== window.location.origin || parsed.pathname === "/login") {
                return "/";
            }
            return `${parsed.pathname}${parsed.search}${parsed.hash}`;
        } catch {
            return "/";
        }
    }

    buildLoginRedirectUrl(targetPath = "") {
        const trimmed = String(targetPath || "").trim();
        if (!trimmed || trimmed === "/" || trimmed === "/login" || !trimmed.startsWith("/") || trimmed.startsWith("//")) {
            return "/login";
        }
        return `/login?redirect=${encodeURIComponent(trimmed)}`;
    }

    executeScripts(container) {
        if (!container) return;
        container.querySelectorAll("script").forEach((oldScript) => {
            const newScript = document.createElement("script");
            Array.from(oldScript.attributes).forEach((attr) =>
                newScript.setAttribute(attr.name, attr.value)
            );
            newScript.textContent = oldScript.textContent;
            oldScript.replaceWith(newScript);
        });
    }


    /**
     * Add a new route to the router.
     * @param {Route} route - The route to add.
     */
    addRoute(route) {
        console.log(`Adding route: ${route.path} with view: ${route.view}`);
        this.routes.push(route);
    }

    pathToRegex(path) {
        const paramNames = [];
        const regexPath = path
            .replace(/\//g, "\\/")
            .replace(/:(\w+)/g, (_, paramName) => {
                paramNames.push(paramName);
                return "([^\\/]+)";
            });

        return {
            regex: new RegExp(`^${regexPath}$`),
            paramNames,
        };
    }

    resolveViewPath(view, modulePath = "") {
        if (typeof view !== "string") return view;
        return view.replaceAll(Route.LOCAL_MODULE_PATH_INDICATOR, modulePath);
    }

    resolveComponentUrl(elementToInclude) {
        const fileName = elementToInclude.endsWith(".html")
            ? elementToInclude
            : `${elementToInclude}.html`;

        return `${ROOT_PATH}/components/${fileName}`.replace(/\/+/g, "/");
    }

    getTargetContainer(position) {
        if (!position) return null;

        let target =
            document.querySelector(`[data-position="${position}"]`) ||
            document.getElementById(position);

        if (target) return target;

        if (position === "navbar") {
            target = document.querySelector("nav") || document.createElement("nav");
            target.dataset.position = "navbar";
            if (!target.parentElement) document.body.prepend(target);
            return target;
        }

        if (position === "footer") {
            target = document.querySelector("footer") || document.createElement("footer");
            target.dataset.position = "footer";
            if (!target.parentElement) document.body.append(target);
            return target;
        }

        target = document.createElement("div");
        target.dataset.position = position;
        document.body.prepend(target);
        return target;
    }

    async loadIncludes(includeElements = []) {
        if (!Array.isArray(includeElements) || includeElements.length === 0) {
            return;
        }

        await Promise.all(
            includeElements.map(async (elementToInclude) => {
                const url = this.resolveComponentUrl(elementToInclude);

                try {
                    const existingContainer =
                        document.querySelector(`[data-position="${elementToInclude}"]`) ||
                        document.getElementById(elementToInclude);
                    if (existingContainer && existingContainer.dataset.component === url) {
                        return;
                    }

                    const response = await fetch(url);
                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}`);
                    }

                    const html = await response.text();
                    const doc = new DOMParser().parseFromString(html, "text/html");

                    const metaEl = doc.querySelector("meta[position], meta[name='position']");
                    const position =
                        metaEl?.getAttribute("position") ||
                        metaEl?.getAttribute("content") ||
                        elementToInclude;

                    const bodyContent = doc.body ? doc.body.innerHTML : html;
                    const container = this.getTargetContainer(position);

                    if (container) {
                        if (container.dataset.component === url) {
                            return;
                        }
                        container.innerHTML = bodyContent;
                        container.dataset.component = url;
                        this.executeScripts(container);
                    }
                } catch (error) {
                    console.error(
                        `Failed to include component "${elementToInclude}" from ${url}:`,
                        error
                    );
                }
            })
        );
    }

    async router() {
        const navId = ++this._navigationId;
        const currentPath = window.location.pathname;
        const user = this.getCurrentUser();
        const isAuth = Boolean(user);

        console.log(`Routing to: ${currentPath}`);

        // Si l'utilisateur est déjà connecté et tente d'accéder à /login -> redirection automatique
        if (currentPath === "/login" && isAuth) {
            await this.replaceTo(this.getSafeRedirectTarget());
            return;
        }

        for (const route of this.routes) {
            console.log(`Checking route: ${route.path} against current path: ${currentPath}`);
            const { regex, paramNames } = this.pathToRegex(route.path);
            const match = currentPath.match(regex);

            if (match) {
                const isProtected =
                    !this.isPublicPath(route.path) ||
                    (Array.isArray(route.requiredRoles) && route.requiredRoles.length > 0);

                if (isProtected && !isAuth) {
                    const target = `${currentPath}${window.location.search}`;
                    await this.replaceTo(this.buildLoginRedirectUrl(target));
                    return;
                }

                if (isAuth && !this.hasRequiredRoles(user, route.requiredRoles)) {
                    await this.replaceTo("/");
                    return;
                }

                await this.loadIncludes(route.includeElements);
                if (navId !== this._navigationId) return;

                const params = {};
                paramNames.forEach((name, index) => {
                    params[name] = decodeURIComponent(match[index + 1]);
                });

                if (typeof route.view === "function") {
                    app.innerHTML = route.view(params);
                } else if (typeof route.view === "string") {
                    const viewUrl = this.resolveViewPath(route.view, route.modulePath);
                    const response = await fetch(viewUrl);
                    const html = await response.text();
                    if (navId !== this._navigationId) return;

                    const doc = new DOMParser().parseFromString(html, "text/html");

                    if (!doc.body || !doc.body.innerHTML) {
                        console.error(`Failed to load view from ${viewUrl}`);
                        app.innerHTML = await this.notFoundView();
                        return;
                    }

                    app.innerHTML = doc.body.innerHTML;
                    this.executeScripts(app);
                }

                window.dispatchEvent(new CustomEvent("router:navigated", {
                    detail: { path: currentPath, route }
                }));
                return;
            }
        }

        app.innerHTML = await this.notFoundView();
        window.dispatchEvent(new CustomEvent("router:navigated", {
            detail: { path: currentPath, route: null }
        }));
    }

    async navigateTo(url) {
        history.pushState(null, null, url);
        await this.router();
    }

    async replaceTo(url) {
        history.replaceState(null, null, url);
        await this.router();
    }

    async setupEventListeners() {
        document.body.addEventListener("click", async (e) => {
            const link = e.target.closest("[data-link]");
            if (link) {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) {
                    return;
                }
                const href = link.getAttribute("href");
                if (!href) return;
                e.preventDefault();
                await this.navigateTo(href);
            }
        });

        await this.router();
        window.addEventListener("popstate", () => this.router());

        const authApi = window.apiHelper || apiHelper;
        if (authApi?.onAuthChange) {
            let isFirstAuthNotification = true;
            authApi.onAuthChange((user) => {
                if (isFirstAuthNotification) {
                    isFirstAuthNotification = false;
                    return;
                }

                const currentPath = window.location.pathname;
                if (user && currentPath === "/login") {
                    this.replaceTo(this.getSafeRedirectTarget());
                } else if (!user && !this.isPublicPath(currentPath)) {
                    const target = `${currentPath}${window.location.search}`;
                    this.replaceTo(this.buildLoginRedirectUrl(target));
                }
            });
        }
    }

    async notFoundView() {
        const route = this.routes.find((r) => r.path === "/404");
        if (route) {
            if (typeof route.view === "function") {
                return route.view();
            }
            if (typeof route.view === "string") {
                const viewUrl = this.resolveViewPath(route.view, route.modulePath);
                const response = await fetch(viewUrl);
                const html = await response.text();
                const doc = new DOMParser().parseFromString(html, "text/html");
                return doc.body?.innerHTML || html;
            }
        }
        return `<h1>404</h1><p>Page not found.</p>`;
    }
}