import Route from "../../router/route.js";
import Module from "../module.js";

const VIEWS = `${Route.LOCAL_MODULE_PATH_INDICATOR}/views`;

export default class ModuleDocInfo extends Module {
    constructor() {
        super("DocInfoModule"); // Expose window.apiHelper.docinfo

        // Décommenter chaque route dès que la vue HTML correspondante est créée
        this.routes = [
            // Accès, Missions, Administration
            // new Route("/docinfo/acces-refuse", `${VIEWS}/commun/acces-refuse.html`, ["navbar"]),
            // new Route("/docinfo/profs/ordres-mission", `${VIEWS}/profs/ordres-mission.html`, ["navbar"]),
            // new Route("/docinfo/administration", `${VIEWS}/administration/index.html`, ["navbar"]),
            // new Route("/docinfo/administration/sanctions", `${VIEWS}/administration/sanctions.html`, ["navbar"]),
            // new Route("/docinfo/administration/notifications", `${VIEWS}/administration/notifications.html`, ["navbar"]),
            // new Route("/docinfo/administration/missions", `${VIEWS}/administration/missions.html`, ["navbar"]),

            // Profs & FAQ
            // new Route("/docinfo/faq", `${VIEWS}/commun/faq.html`, ["navbar"]),
            // new Route("/docinfo/profs", `${VIEWS}/profs/index.html`, ["navbar"]),
            // new Route("/docinfo/profs/checklist", `${VIEWS}/profs/checklist.html`, ["navbar"]),
            // new Route("/docinfo/profs/guide", `${VIEWS}/profs/guide.html`, ["navbar"]),

            // Espace documentaire
            // new Route("/docinfo", `${VIEWS}/commun/index.html`, ["navbar"]),
            // new Route("/docinfo/reglement", `${VIEWS}/commun/reglement.html`, ["navbar"]),
            // new Route("/docinfo/livret-pn", `${VIEWS}/commun/livret-pn.html`, ["navbar"]),
            // new Route("/docinfo/competences", `${VIEWS}/commun/competences.html`, ["navbar"]),
            // new Route("/docinfo/mcc", `${VIEWS}/commun/mcc.html`, ["navbar"]),
            // new Route("/docinfo/ressources", `${VIEWS}/commun/ressources.html`, ["navbar"]),
        ];

        this.defineApi({
            getAccess() {
                return this.get("access");
            },

            // Missions
            getMyMissions(query = "") {
                return this.get(`missions/mine${query ? `?${query}` : ""}`);
            },
            getAllMissions(query = "") {
                return this.get(`missions${query ? `?${query}` : ""}`);
            },
            getMission(id) {
                return this.get(`missions/${encodeURIComponent(id)}`);
            },
            createMission(payload) {
                return this.post("missions", payload);
            },
            decideMission(id, payload) {
                return this.put(`missions/${encodeURIComponent(id)}/decision`, payload);
            },

            // Sanctions & Notifications
            getSanctions(query = "") {
                return this.get(`sanctions${query ? `?${query}` : ""}`);
            },
            getSanction(id) {
                return this.get(`sanctions/${encodeURIComponent(id)}`);
            },
            getNotificationTemplates() {
                return this.get("notifications/templates");
            },
            getNotifications() {
                return this.get("notifications");
            },
            archiveNotification(payload) {
                return this.post("notifications", payload);
            },

            // Checklist & FAQ
            getChecklist() {
                return this.get("checklist");
            },
            toggleChecklistStep(stepId, payload) {
                return this.put(`checklist/${encodeURIComponent(stepId)}`, payload);
            },
            getFaq() {
                return this.get("faq");
            },
            submitQuestion(payload) {
                return this.post("faq", payload);
            },
        });
    }
}
