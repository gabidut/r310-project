import Route from "../../router/route.js";
import Module from "../module.js";
import {initHome} from "./pages/home.js";
import {initPlaceholder} from "./pages/placeholder.js";

const VIEWS_PATH = `${Route.LOCAL_MODULE_PATH_INDICATOR}/views`;

const PAGES = {
    home: {
        active: "home",
        init: initHome,
    },
    recherche: {
        active: "recherche",
        title: "Recherche",
        subtitle: "Recherchez dans les décisions et les comptes rendus du département.",
        icon: "bi-search",
        description: "La recherche transverse permettra de retrouver rapidement une décision ou un compte rendu à partir de son nom, de sa date, de son type ou de ses mots-clés.",
        nextStep: "Étape 7 — interface de recherche unifiée",
    },
    decisions: {
        active: "decisions",
        title: "Décisions",
        subtitle: "Consultez les décisions officielles et les archives du département.",
        icon: "bi-journal-check",
        description: "La liste, les filtres et le détail des décisions seront disponibles dans cette interface.",
        nextStep: "Étape 8 — interface décisions",
        action: {
            label: "Nouvelle décision",
            href: "/decision/decisions?action=nouvelle",
            icon: "bi-plus-lg",
        },
        actionRestreinte: "La création et la modification des décisions sont réservées aux gestionnaires du département.",
    },
    decision: {
        active: "decisions",
        title: "Détail d'une décision",
        subtitle: "Consultez les informations complètes d'une décision.",
        icon: "bi-file-earmark-text",
        description: "La fiche détaillée d'une décision, ses mots-clés, son document et son historique seront affichés ici.",
        nextStep: "Étape 8 — interface décisions",
    },
    "comptes-rendus": {
        active: "comptes-rendus",
        title: "Comptes rendus",
        subtitle: "Consultez les comptes rendus des instances et les archives du département.",
        icon: "bi-journal-text",
        description: "La liste, les filtres et le détail des comptes rendus seront disponibles dans cette interface.",
        nextStep: "Étape 9 — interface comptes rendus",
        action: {
            label: "Nouveau compte rendu",
            href: "/decision/comptes-rendus?action=nouveau",
            icon: "bi-plus-lg",
        },
        actionRestreinte: "La création et la modification des comptes rendus sont réservées aux gestionnaires du département.",
    },
    "compte-rendu": {
        active: "comptes-rendus",
        title: "Détail d'un compte rendu",
        subtitle: "Consultez les informations complètes d'un compte rendu.",
        icon: "bi-file-earmark-text",
        description: "La fiche détaillée d'un compte rendu, ses décisions liées et son document seront affichés ici.",
        nextStep: "Étape 9 — interface comptes rendus",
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
