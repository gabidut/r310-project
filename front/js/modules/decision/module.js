import Route from "../../router/route.js";
import Module from "../module.js";
import {initAgenda} from "./pages/agenda.js";
import {initAudit} from "./pages/audit.js";
import {initCompteRendu} from "./pages/compte-rendu.js";
import {initComptesRendus} from "./pages/comptes-rendus.js";
import {initHome} from "./pages/home.js";
import {initDecision} from "./pages/decision.js";
import {initDecisions} from "./pages/decisions.js";
import {initPlaceholder} from "./pages/placeholder.js";
import {initRecherche} from "./pages/recherche.js";

const VIEWS_PATH = `${Route.LOCAL_MODULE_PATH_INDICATOR}/views`;

const PAGES = {
    home: {
        active: "home",
        init: initHome,
    },
    recherche: {
        active: "recherche",
        init: initRecherche,
    },
    decisions: {
        active: "decisions",
        init: initDecisions,
    },
    decision: {
        active: "decisions",
        init: initDecision,
    },
    "comptes-rendus": {
        active: "comptes-rendus",
        init: initComptesRendus,
    },
    "compte-rendu": {
        active: "comptes-rendus",
        init: initCompteRendu,
    },
    agenda: {
        active: "agenda",
        init: initAgenda,
    },
    audit: {
        active: "home",
        init: initAudit,
    },
};

export default class ModuleDecision extends Module {
    constructor() {
        super("DecisionModule");

        this.routes = [
            new Route("/decision", `${VIEWS_PATH}/home.html`, ["navbar"]),
            new Route("/decision/recherche", `${VIEWS_PATH}/recherche.html`, ["navbar"]),
            new Route("/decision/decisions", `${VIEWS_PATH}/decisions.html`, ["navbar"]),
            new Route("/decision/decisions/:id", `${VIEWS_PATH}/decision.html`, ["navbar"]),
            new Route("/decision/comptes-rendus", `${VIEWS_PATH}/comptes-rendus.html`, ["navbar"]),
            new Route("/decision/comptes-rendus/:id", `${VIEWS_PATH}/compte-rendu.html`, ["navbar"]),
            new Route("/decision/agenda", `${VIEWS_PATH}/agenda.html`, ["navbar"]),
            new Route("/decision/audit", `${VIEWS_PATH}/audit.html`, ["navbar"]),
        ];

        this.defineApi({
            meta() {
                return this.get("meta");
            },
            rechercher(params = {}) {
                return this.get("recherche", params);
            },
            listerDecisions(params = {}) {
                return this.get("decisions", params);
            },
            obtenirDecision(id) {
                return this.get(`decisions/${encodeURIComponent(id)}`);
            },
            creerDecision(data) {
                return this.post("decisions", data);
            },
            modifierDecision(id, data) {
                return this.put(`decisions/${encodeURIComponent(id)}`, data);
            },
            supprimerDecision(id) {
                return this.delete(`decisions/${encodeURIComponent(id)}`);
            },
            listerComptesRendus(params = {}) {
                return this.get("comptes-rendus", params);
            },
            obtenirCompteRendu(id) {
                return this.get(`comptes-rendus/${encodeURIComponent(id)}`);
            },
            creerCompteRendu(data) {
                return this.post("comptes-rendus", data);
            },
            modifierCompteRendu(id, data) {
                return this.put(`comptes-rendus/${encodeURIComponent(id)}`, data);
            },
            supprimerCompteRendu(id) {
                return this.delete(`comptes-rendus/${encodeURIComponent(id)}`);
            },
            agenda() {
                return this.get("agenda");
            },
            creerReunion(data) {
                return this.post("reunions", data);
            },
            audit(params = {}) {
                return this.get("audit", params);
            },
            diffusionOptions() {
                return this.get("diffusion/options");
            },
            envoyerDiffusion(data) {
                return this.post("diffusion/envoyer", data);
            },
        });

        this.chargerStyles();

        window.decisionModule = {
            mount: (root) => this.monterPage(root),
        };
    }

    chargerStyles() {
        if (typeof document === "undefined" || document.querySelector("link[data-decision-styles]")) {
            return;
        }

        const lien = document.createElement("link");
        lien.rel = "stylesheet";
        lien.href = new URL("./styles/decision.css", import.meta.url).href;
        lien.dataset.decisionStyles = "";
        document.head.appendChild(lien);
    }

    monterPage(root) {
        if (!root) return;

        const page = root.dataset.decisionPage || "home";
        const config = PAGES[page] || PAGES.home;
        const initialiser = config.init || initPlaceholder;
        initialiser(root, config);
    }
}
