# Documentation API — Module Vie étudiante (`GET`)

## 1. `GET /ve/bde/events`
Récupère la liste des événements et publications **à venir** du BDE (filtrage automatique côté backend sur `BDE_DATE >= maintenant`).

- **Contrôleur :** `BdeController@getEvents`
- **Ressource :** `BdeResource`
- **Réponse (`200 OK`) :**

```json
{
  "events": [
    {
      "id": "BDE_01",
      "type": {
        "id": "TYB_01",
        "label": "Evenement"
      },
      "studentId": "PER_BDE_01",
      "title": "Week-end d integration",
      "desc": "Weekend en Normandie en octobre",
      "date": "2026-10-17 09:00:00",
      "place": "Base de loisirs de Pont-d'Ouilly, Normandie"
    }
  ]
}
```

| Champ | Type | Description |
| :--- | :--- | :--- |
| `events[].id` | `string` | Identifiant unique de la publication (`BDE_ID`) |
| `events[].type.id` | `string \| null` | Identifiant du type (`TYB_ID`) |
| `events[].type.label` | `string \| null` | Libellé du type (`TYB_LIBELLE`) |
| `events[].studentId` | `string` | Identifiant de l'étudiant auteur (`PER_ID`) |
| `events[].title` | `string` | Titre de l'événement (`BDE_TITRE`) |
| `events[].desc` | `string \| null` | Description (`BDE_DESCRIPTION`) |
| `events[].date` | `string` | Date et heure de l'événement (`BDE_DATE`) |
| `events[].place` | `string \| null` | Lieu de l'événement (`BDE_LIEU`) |

---

## 2. `GET /ve/bde/info`
Récupère les informations générales de configuration du BDE.

- **Contrôleur :** `BdeController@getInfo`
- **Ressource :** `BdeInfoResource`
- **Réponse (`200 OK`) :**

```json
{
  "bde": [
    {
      "id": 1,
      "mail": "bde.info@unicaen.fr",
      "room": "Campus 3 - Salle BDE (Bât. A)",
      "price": 10.0
    }
  ]
}
```

| Champ | Type | Description |
| :--- | :--- | :--- |
| `info[].id` | `int` | Identifiant unique de la configuration (`CBD_ID`) |
| `info[].mail` | `string` | Adresse e-mail de contact du BDE (`CBD_MAIL`) |
| `info[].room` | `string` | Localisation / salle du BDE (`CBD_SALLE`) |
| `info[].price` | `float` | Tarif d'adhésion au BDE (`CBD_TARIF`) |

---

## 3. `GET /ve/ru/info`
Récupère les horaires d'ouverture habituels du Restaurant Universitaire (CROUS).

- **Contrôleur :** `RuController@getInfo`
- **Ressource :** `RuResource`
- **Réponse (`200 OK`) :**

```json
{
  "ru": [
    {
      "day": "Lundi",
      "open_at": "11:30:00",
      "close_at": "14:00:00"
    },
    {
      "day": "Samedi",
      "open_at": null,
      "close_at": null
    }
  ]
}
```

| Champ | Type | Description |
| :--- | :--- | :--- |
| `ru[].day` | `string` | Jour de la semaine (`HCR_JOUR`) |
| `ru[].open_at` | `string \| null` | Heure d'ouverture (`HCR_OUVERTURE`), `null` si fermé |
| `ru[].close_at` | `string \| null` | Heure de fermeture (`HCR_FERMETURE`), `null` si fermé |

---

## 4. `GET /ve/ru/closing`
Récupère la liste des fermetures exceptionnelles ou statuts spécifiques du RU.

- **Contrôleur :** `RuController@getClosing`
- **Ressource :** `RuClosingResource`
- **Réponse (`200 OK`) :**

```json
{
  "ru": [
    {
      "date": "2026-12-25",
      "status": "Fermé",
      "raison": "Fermeture de Noël"
    }
  ]
}
```

| Champ | Type | Description |
| :--- | :--- | :--- |
| `ru[].date` | `string` | Date concernée (`CRO_DATE`) |
| `ru[].status` | `string` | Statut du RU (`CRO_STATUT`) |
| `ru[].raison` | `string \| null` | Motif de la fermeture (`CRO_RAISON`) |

---

## 5. `GET /ve/ru/help`
Récupère la liste des informations d'aides financières, bourses et logements publiées par le CROUS.

- **Contrôleur :** `RuController@getHelp`
- **Ressource :** `RuResourceHelp`
- **Réponse (`200 OK`) :**

```json
{
  "ru": [
    {
      "id": "ACR_01",
      "section": "Bourses",
      "title": "Bourses sur critères sociaux",
      "desc": "Constituez votre dossier social étudiant (DSE) avant la date limite.",
      "link": "[https://www.messervices.etudiant.gouv.fr](https://www.messervices.etudiant.gouv.fr)",
      "limited_date": "2026-05-31",
      "status": "Publié",
      "update_at": "2026-10-27 10:00:00"
    }
  ]
}
```

| Champ | Type | Description |
| :--- | :--- | :--- |
| `ru[].id` | `string` | Identifiant unique de l'aide (`ACR_ID`) |
| `ru[].section` | `string` | Rubrique (`ACR_RUBRIQUE` : ex. `Bourses`, `Aides`, `Logement`) |
| `ru[].title` | `string` | Titre de l'information (`ACR_TITRE`) |
| `ru[].desc` | `string \| null` | Description détaillée (`ACR_DESCRIPTION`) |
| `ru[].link` | `string \| null` | Lien externe d'information (`ACR_LIEN`) |
| `ru[].limited_date` | `string \| null` | Date limite de démarche (`ACR_DATE_LIMITE`) |
| `ru[].status` | `string` | Statut de publication (`ACR_STATUT` : `Publié` / `Brouillon`) |
| `ru[].update_at` | `string` | Date de dernière mise à jour (`ACR_DATE_MAJ`) |