export function formaterDate(texte) { const date = new Date(texte.replace(" ", "T"));
    return date.toLocaleString("fr-FR", {
        day: "numeric",
        month: "long",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit"
    }); 
}
export function libelleStatut(statut) {  
    switch (statut) {
        case "Justifiee":
            return "Justifiée";
        case "Non justifiee":
            return "Non justifiée";
        case "En attente":
            return "En attente";
        default:
            return statut;
    } 
}
export function classeStatut(statut) {
    switch (statut) {
        case "Justifiee":
            return "abs-statut abs-statut-justifiee";
        case "Non justifiee":
            return "abs-statut abs-statut-non-justifiee";
        default:
            return "abs-statut";
    } 
}