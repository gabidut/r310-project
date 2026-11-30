# API Documentation — Poursuite d'étude

Ce document décrit le contrat d'interface de la route permettant de récupérer les informations liées à une poursuite étude

---

# Sommaire

1. [Information sur les écoles supérieurs](#1-information-sur-les-écoles-supérieurs)

---

## 1. Information sur les écoles supérieurs

```
routes : /back/pse/infoecole
```

réponse type:

```json
{
  "status": 200,
  "data": {
    "schools": [
      {
        "id": "ECO_01",
        "name": "Ecole Ingenieurs Normandie",
        "city": "Caen",
        "address": "10 rue de la Gare",
        "postal_code": "14000",
        "mail": "admissions@ein-normandie.fr",
        "telephone": "0231000101",
        "description": "Ecole d ingenieurs generaliste",
        "ambassadors": [
          "PER_03",
          "PER_08"
        ],
        "keywords": [
          "informatique",
          "ingenieur",
          "international"
        ]
      }
    ]
  }
}
```

### `XXX Statut error` — Erreur serveur

En cas d'erreur de connexion à la base de données ou d'exception non gérée lors de la sérialisation.

```json
{
  "status": xxx,
  "message": ""
}
```
