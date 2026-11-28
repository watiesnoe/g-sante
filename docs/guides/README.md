# Guides d'utilisation G-SANTÉ — déploiement pilote

Un guide par poste de travail. Imprimez celui de chaque agent et gardez-le près du poste.

| Guide | Pour qui | Rôle dans l'application |
|---|---|---|
| [00 — Premiers pas](00-premiers-pas.md) | Tout le monde | — |
| [01 — Accueil et secrétariat](01-accueil-secretariat.md) | Agent d'accueil, secrétaire | `secretaire` |
| [02 — Caisse et comptabilité](02-caisse-comptabilite.md) | Caissier, comptable | `comptable` |
| [03 — Médecin](03-medecin.md) | Médecin | `medecin` |
| [04 — Infirmier(e)](04-infirmier.md) | Infirmier(e), major | `infirmier` |
| [05 — Sage-femme](05-sage-femme.md) | Sage-femme | `sage_femme` |
| [06 — Laboratoire et imagerie](06-laboratoire.md) | Laborantin, technicien | `laborantin` |
| [07 — Pharmacie](07-pharmacie.md) | Pharmacien, dispensateur | `pharmacien` |
| [08 — Gestion du stock](08-gestion-stock.md) | Gestionnaire de stock | `gestionnaire_stock` |
| [09 — Administration](09-administration.md) | Responsable, administrateur | `admin` |
| [10 — Installation](10-installation.md) | Technicien qui installe le serveur | — |
| [11 — Références médicales](11-references-medicales.md) | Soignants : guides des médicaments et clinique, fiches de synthèse | `medecin`, `pharmacien`… |

## À savoir avant de lire

- **Ce que vous voyez dépend de deux choses** : votre rôle, et les modules actifs de votre établissement (un cabinet n'a pas de maternité, un CSRéf n'a pas de bloc opératoire par défaut). Si un menu de ce guide n'apparaît pas chez vous, c'est normal : demandez à l'administrateur s'il doit être activé.
- **Rien ne s'efface.** Une erreur se corrige par une annulation (avec motif) ou un addendum ; l'original reste visible dans le journal d'audit.
- **Pendant le pilote**, continuez à tenir les registres papier en parallèle. Chaque soir, comparez le nombre de patients et le total de caisse entre le papier et l'application, et notez tout écart dans le cahier de suivi du pilote.

Pour les imprimer : dossier [pdf/](pdf/). Après modification d'un guide, relancez `./generer-pdf.sh`.
