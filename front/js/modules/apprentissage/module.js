import Route from "../../router/route.js";
import Module from "../module.js";

const VIEWS = `${Route.LOCAL_MODULE_PATH_INDICATOR}/views`;

// rôles (ROL_ID) autorisés, le back vérifie aussi à chaque requête
const SECRETARIAT = ["101", "304"];
const ENSEIGNANTS = ["501", "502", "503", "504"];
const ENTREPRISE = ["705"];
const ETUDIANTS = ["601", "602", "603", "604"];
const TOUS = [...SECRETARIAT, ...ENSEIGNANTS, ...ENTREPRISE, ...ETUDIANTS];

const page = (chemin, vue, roles) => new Route(`/apprentissage${chemin}`, `${VIEWS}/${vue}.html`, ["navbar"], roles);

export default class ModuleApprentissage extends Module {
    constructor() {
        super("ApprentissageModule", {
            displayName: "Apprentissage",
            description: "Offres, suivi des apprentis et soutenances",
            entrypoint: "/apprentissage",
        });

        this.routes = [
            page("", "index", TOUS),
            page("/accueil", "accueil", ETUDIANTS),
            page("/infos", "infos", ETUDIANTS),
            page("/recherche", "recherche", ETUDIANTS),
            page("/profil", "profil", ETUDIANTS),
            page("/mon-apprentissage", "monapprentissage", ETUDIANTS),
            page("/mes-apprentis", "mesapprentis", ENSEIGNANTS),
            page("/evaluation", "evaluation", [...ENSEIGNANTS, ...ENTREPRISE]),
            page("/gestion", "gestion", SECRETARIAT),
            page("/absences", "absences", SECRETARIAT),
            page("/documents", "documents", [...SECRETARIAT, ...ENTREPRISE]),
            page("/entreprise", "entreprise", ENTREPRISE),
            page("/planning", "planning", TOUS),
        ];

        this.defineApi({
            getVue() {
                return this.get();
            },
            getDates() {
                return this.get("dates");
            },
            getContacts() {
                return this.get("contacts");
            },

            // profil de l'étudiant
            getProfil() {
                return this.get("profil");
            },
            modifierProfil(donnees) {
                return this.put("profil", donnees);
            },
            signalerEntreprise(entreprise) {
                return this.post("profil/entreprise", { entreprise });
            },

            // fiches des apprentis
            getChoix() {
                return this.get("choix");
            },
            getApprentis() {
                return this.get("apprentis");
            },
            getApprenti(id) {
                return this.get(`apprentis/${encodeURIComponent(id)}`);
            },
            ajouterApprenti(etudiantId) {
                return this.post("apprentis", { etudiantId });
            },
            modifierApprenti(id, donnees) {
                return this.put(`apprentis/${encodeURIComponent(id)}`, donnees);
            },
            ajouterJalon(apprentiId, libelle, date) {
                return this.post(`apprentis/${encodeURIComponent(apprentiId)}/jalons`, { libelle, date });
            },
            cocherJalon(id, fait) {
                return this.put(`jalons/${encodeURIComponent(id)}`, { fait });
            },

            // offres et candidatures
            getOffres() {
                return this.get("offres");
            },
            getEntreprises() {
                return this.get("entreprises");
            },
            getCandidatures() {
                return this.get("candidatures");
            },
            postuler(offreId) {
                return this.post(`offres/${encodeURIComponent(offreId)}/candidature`);
            },
            repondreCandidature(id, statut) {
                return this.put(`candidatures/${encodeURIComponent(id)}`, { statut });
            },

            // absences
            getAbsences() {
                return this.get("absences");
            },
            ajouterAbsence(donnees) {
                return this.post("absences", donnees);
            },
            modifierAbsence(id, statut) {
                return this.put(`absences/${encodeURIComponent(id)}`, { statut });
            },
            relancerAbsence(id) {
                return this.post(`absences/${encodeURIComponent(id)}/relance`);
            },
            alerterAbsences(apprentiId) {
                return this.post(`apprentis/${encodeURIComponent(apprentiId)}/alerte`);
            },

            // documents
            getDocuments() {
                return this.get("documents");
            },
            getDocument(id) {
                return this.get(`documents/${encodeURIComponent(id)}`);
            },
            deposerDocument(donnees) {
                return this.post("documents", donnees);
            },
            remplacerDocument(id, fichier) {
                return this.put(`documents/${encodeURIComponent(id)}`, fichier);
            },
            supprimerDocument(id) {
                return this.delete(`documents/${encodeURIComponent(id)}`);
            },

            // soutenances
            getSoutenances() {
                return this.get("soutenances");
            },
            planifierSoutenance(apprentiId, donnees) {
                return this.put(`soutenances/${encodeURIComponent(apprentiId)}`, donnees);
            },
            getEvaluations(apprentiId) {
                return this.get(`evaluations/${encodeURIComponent(apprentiId)}`);
            },
            enregistrerEvaluation(apprentiId, donnees) {
                return this.put(`evaluations/${encodeURIComponent(apprentiId)}`, donnees);
            },
        });
    }
}
