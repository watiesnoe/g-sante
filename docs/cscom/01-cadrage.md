# Module CSCOM — bilan de cadrage (phase 1)

24 décembre 2026. Comparaison entre le plan de réalisation du module CSCOM et le code de G-SANTÉ (106 migrations, 99 modèles).

## Ce qui existe déjà

La colonne « à réutiliser » du plan est en grande partie confirmée. Plusieurs tables prévues par le plan existent sous un autre nom : elles seront **étendues, pas doublées**.

| Besoin du plan | Dans G-SANTÉ | Écart pour le CSCOM |
|---|---|---|
| Plusieurs établissements dans une base | Oui : `etablissement_user`, établissement courant, cloisonnement par établissement | Aucun |
| Type d'établissement et modules par type | `Etablissement::TYPES`, `PROFILS`, règles par type | **Fait** : type CSCOM ajouté (voir plus bas) |
| Lots et péremption (`lots_medicament`) | `lots` : numéro, date de péremption, quantité, magasin | Prix d'achat par lot à ajouter si le DRC facture par lot |
| Mouvements de stock (`mouvements_stock`) | `mouvement_stocks` : écriture définitive, correction par mouvement inverse, sortie du lot qui périme le premier | Aucun |
| Lot périmé non vendu, stock jamais négatif | Déjà appliqué par `StockService` | À couvrir par les tests du module (vente concurrente) |
| Calcul de la commande | `BesoinsService` : consommation moyenne, mois à couvrir, stock de sécurité, quantités déjà commandées | Le DRC devient un fournisseur ; garder quantité proposée et quantité commandée (déjà dans `DemandeAchat`) |
| Commande au DRC (`commandes_drc`, `lignes_commande`) | `demande_achats` (proposition approuvée), `commandes`, `receptions` | Réception à **plusieurs signatures** à ajouter |
| Inventaire avec écarts (`inventaires`) | `inventaires`, `inventaire_lignes`, validation | Validation d'un écart par une **deuxième personne** à vérifier |
| Caisse, encaissement | `caisse_sessions` (ouverte → fermée → validée), `caisse_mouvements` (annulation par mouvement inverse) | **Deux comptes** (prestations, médicaments) à créer ; la provenance de chaque encaissement (ticket ou ordonnance) est déjà enregistrée, ce qui permet la répartition |
| Clôture (`clotures`) | Clôture **journalière** de chaque session de caisse | Clôture **mensuelle** et mois verrouillé à créer |
| Dépenses (`demandes_depense`, `validations`) | `depenses` : brouillon → soumise → validée → payée, justificatif, ligne budgétaire | **Double validation** président + trésorier à ajouter (une seule validation aujourd'hui) |
| Budget | `lignes_budgetaires`, blocage en cas de dépassement | Réutilisable pour le budget du microplan |
| Rapport mensuel | `rapports_periodiques` : brouillon → validé → transmis, export CSV et DHIS2 | Ajouter les indicateurs CSCOM (couverture CPN, vaccination…) et l'état de gestion |
| Référence vers le CSRéf | `references` : référence, évacuation, contre-référence ; le CSRéf enregistre déjà le « CSCom d'origine » du patient | Aucun pour la version 1 |
| Personnel, gardes | `gardes`, emploi du temps, module « Personnel et gardes » | Contrats à ajouter (version 1 si le temps le permet) |
| Maternité | Grossesses, CPN, accouchements, nouveau-nés | Aucun |
| Journal d'audit | Toutes les modifications des modèles audités (auteur, avant / après) | Aucun |

## Ce qui manque entièrement

- **Gouvernance** : ASACO, organes, membres, mandats, réunions, procès-verbaux, convention avec la commune.
- **Comptes séparés** prestations / médicaments, dépôts, clôture mensuelle.
- **Microplan** annuel et son suivi.
- **Rôles de l'ASACO** : président, trésorier, commissaire aux comptes, comité de surveillance, lecture pour la commune ou le district.

## Fait le 24 décembre 2026 : socle du type CSCOM (phase 2, première tâche)

- Le **CSCOM** est le cinquième type d'établissement : création depuis **Plateforme → Nouvel espace**.
- Modules pré-cochés pour un CSCOM : rendez-vous, ordonnances, laboratoire, pharmacie / stock, maternité, références, gratuités, rapports mensuels, dépenses, budget, personnel et gardes.
- Chaque règle de fonctionnement a une valeur CSCOM, notamment :
  - clôture de caisse validée par un responsable ;
  - séparation des tâches ;
  - un seul guichet et un seul dépôt ;
  - commande couvrant 1 mois ;
  - paiement avant la consultation ;
  - pas de triage.
- **Aire de santé** (table `aires_sante`) : commune, population, année de référence, villages couverts. Le propriétaire la renseigne dans **Paramètres → Établissement**. La région et le district restaient déjà sur la fiche de l'établissement.
- Données de démonstration : « CSCOM DJIGUIYA », fictif, avec son aire de santé et un compte par rôle existant (`*@cscom-djiguiya.ml`).
- Tests : `tests/Feature/Cscom/TypeCscomTest.php`. Ils vérifient aussi que **chaque règle a une valeur pour chaque type**, pour que les futurs types n'en oublient aucune.

## Fait le 24 décembre 2026 : caisses et comptes paramétrables (phase 3, première tâche)

Décision du 24 décembre : **plusieurs caisses et plusieurs comptes, paramétrés par le propriétaire** (Paramètres → Caisses et comptes).

- **Comptes** (table `comptes_caisse`) : le propriétaire en crée autant qu'il veut. Un CSCOM reçoit d'office « Prestations » et « Médicaments ».
- **Affectation** (table `affectations_comptes`) : chaque nature d'opération va dans un compte. Les natures sont :
  - consultations et actes (tickets) ;
  - examens ;
  - hospitalisation ;
  - médicaments (ordonnances) ;
  - paiement des fournisseurs ;
  - dépenses ;
  - autres.
- **Caisses** : chaque guichet est rattaché aux comptes qu'il encaisse. Le guichet du dépôt refuse une consultation ; une caisse unique peut encaisser les deux comptes.
- **Imputation automatique** : chaque mouvement de caisse garde son compte (`caisse_mouvements.compte_caisse_id`), fixé à la création. Une annulation reste sur le compte d'origine. Le solde de chaque compte est calculé à partir des mouvements.
- Sans compte paramétré (cabinet, clinique…), la caisse fonctionne comme avant.
- Tests : `tests/Feature/Cscom/ComptesCaisseTest.php`.

## Fait le 27 décembre 2026 : livre de caisse et clôture mensuelle par compte (phase 3, deuxième tâche)

Écran **Caisse → Livre de caisse** (`LivreCaisseController`, `LivreCaisseService`), ouvert au propriétaire et aux responsables qui valident les clôtures (`caisse.valider_cloture`).

- **Livre du mois** pour un compte : report du mois précédent, chaque mouvement dans l'ordre avec son solde courant, totaux des entrées et des sorties, solde de clôture. Il s'imprime depuis le navigateur.
- **Clôture mensuelle** (table `clotures_comptes`) :
  - un mois ne se clôture qu'une fois terminé ;
  - les mois se clôturent dans l'ordre, sans en sauter ;
  - toutes les caisses qui ont des opérations du mois doivent être clôturées ;
  - on saisit le solde constaté, et un écart doit être justifié.
- **Verrouillage** : une clôture ne se modifie ni ne se supprime (`Inalterable`). Aucun mouvement ne peut plus être passé dans un mois clôturé. L'annulation d'une opération d'un mois clôturé s'inscrit dans le mois courant.
- Pas de réouverture d'un mois clôturé (à décider si le district en demande une, avec quelle autorisation).
- Tests : `tests/Feature/Cscom/LivreCaisseTest.php`.

## Fait le 27 décembre 2026 : dépôts en banque (phase 3, troisième tâche)

- **Comptes bancaires** (table `comptes_bancaires`, Paramètres → Caisses et comptes, partie 4). Chacun est rattaché au compte de caisse dont il reçoit l'argent.
- **Dépôt** (table `depots_banque`, Caisse → Dépôts en banque) :
  - il se fait depuis une caisse ouverte qui tient le compte ;
  - il ne peut pas dépasser l'argent en caisse du compte ;
  - on saisit le montant, la date, le n° de bordereau, le déposant et, si on veut, le scan du bordereau ;
  - il passe en **sortie** au livre de caisse du compte.
- **Confirmation** par un autre responsable (séparation des tâches), sur le bordereau visé ou le relevé bancaire.
- **Annulation** possible tant que le dépôt n'est pas confirmé. Le montant revient en caisse par l'écriture inverse.
- Droits : comme le livre de caisse (`caisse.valider_cloture` ou propriétaire).
- Pas de rapprochement avec le solde du relevé bancaire (frais, virements reçus) : à prévoir si le district le demande.
- Tests : `tests/Feature/Cscom/DepotsBanqueTest.php`.

## Fait le 27 décembre 2026 : double validation des dépenses et compte payeur (phase 3, dernière tâche)

- **Règle « Double validation des dépenses »** (`finance.double_validation`). Elle est active par défaut au CSCOM et désactivée ailleurs. Le propriétaire peut la changer dans les règles de fonctionnement.
- **Circuit avec la règle active** :
  - une dépense soumise doit recevoir l'accord du **président** et celui du **trésorier** de l'ASACO, dans n'importe quel ordre ;
  - elle reste « À valider » après le premier accord, et la liste indique l'accord qui manque ;
  - le paiement est refusé tant qu'un accord manque ;
  - le DTC, le propriétaire et tout autre responsable ne peuvent pas valider ;
  - une même personne ne donne pas deux accords, et une fonction n'en donne qu'un ;
  - l'auteur de la dépense ne la valide pas (séparation des tâches) ;
  - le président ou le trésorier peut **rejeter seul**, avec un motif.
- **Historique** (table `validations_depense`) : chaque accord et chaque rejet, avec son auteur, sa fonction et sa date. Il ne se modifie pas.
- **Compte payeur** (`depenses.compte_caisse_id`) :
  - il est choisi à la saisie. Par défaut, c'est le compte affecté aux dépenses ;
  - le paiement sort de ce compte, depuis une caisse qui le tient ;
  - le paiement ne peut pas dépasser l'argent en caisse du compte.
- Correction au passage : l'identifiant DHIS2 valait `true` par défaut pour le CSCOM au lieu d'être vide.
- Tests : `tests/Feature/Cscom/DoubleValidationDepensesTest.php`.

**Phase 3 terminée** pour la version 1. Hors périmètre pour l'instant :
- le transfert du compte « Médicaments » vers « Prestations », qui exige un bilan positif et une décision du conseil ;
- l'état mensuel en PDF (phase 5).

## Fait le 27 décembre 2026 : ASACO, organes, membres et mandats (phase 2, deuxième tâche)

Écran **Administration → ASACO** (`AsacoController`, `AsacoService`). C'est un nouveau module « ASACO », coché d'office pour les CSCOM.

- **Fiche** (table `asacos`) : nom, sigle, siège, n° et date du récépissé, assemblée constitutive. Elle est créée à la création d'un CSCOM.
- **Membres** (table `membres_asaco`) : prénom, nom, téléphone, village, profession.
- **Mandats** (table `mandats_asaco`) :
  - un organe : assemblée générale, conseil d'administration, comité de gestion ou comité de surveillance ;
  - une fonction et une voix (délibérative ou consultative) ;
  - une date de début, une fin prévue, puis la clôture effective avec son motif.

  Un seul président et un seul trésorier à la fois : un second mandat sur la même période est refusé.
- **Comptes des élus** :
  - seuls le président et le trésorier en mandat reçoivent un compte. Le mot de passe provisoire n'est affiché qu'une fois et doit être changé à la première connexion ;
  - le rôle (`president_asaco`, `tresorier_asaco`) suit le mandat. Il est retiré à la clôture, et chaque nuit (`asaco:mandats`) si la fin prévue est dépassée. Sans autre rôle, le compte est désactivé ; il se réactive avec un nouveau mandat ;
  - ces deux rôles ne s'attribuent pas depuis l'écran des utilisateurs.
- **Droits** : les élus ne voient jamais les dossiers des patients.
  - Le président consulte l'ASACO, le livre de caisse et les dépôts (nouveau droit `caisse.livre`, lecture seule), valide les dépenses et consulte le budget.
  - Le trésorier a en plus la validation des clôtures de caisse, les dépôts en banque, la clôture mensuelle et l'annulation.
- **Démonstration** : ASACO fictive du CSCOM DJIGUIYA, avec 4 membres. Les comptes `president@cscom-djiguiya.ml` et `tresorier@cscom-djiguiya.ml` sont créés au prochain passage du seeder de démonstration.
- Tests : `tests/Feature/Cscom/AsacoTest.php`, `DemoCscomTest.php`.

Pas encore fait (phase 2 ou 5) : convention avec la commune et ses engagements, réunions et procès-verbaux, rôles commissaire aux comptes et comité de surveillance avec compte (décision du 24 décembre : non).

## Fait le 28 décembre 2026 : contrôles du dépôt de médicaments (phase 4)

**Commission de réception.** Nouvelle règle « Signatures exigées avant qu'une réception de médicaments entre en stock » (`stock.signatures_reception`) : *réceptionnaire seul* (défaut hors CSCOM, comportement d'avant), *réceptionnaire et un responsable*, ou *commission* (défaut CSCOM : réceptionnaire, un responsable et un élu de l'ASACO). Sans module ASACO, la commission se limite au responsable.
- À la saisie, la réception est « À signer » : les quantités sont réservées sur la commande, rien n'entre en stock.
- Chaque signataire (droit `stock.signer_reception` ; donné à l'administrateur, au président et au trésorier) signe sur la fiche, avec des observations. Une personne ne signe qu'une fois ; en commission, il faut exactement un responsable et un élu.
- À la dernière signature, les lots entrent en stock. Le bon de réception PDF liste les signataires.
- Un signataire peut refuser la réception (motif obligatoire) : elle est annulée, les quantités sont rendues à la commande.
- Une réception contrôlée par la commission ne se modifie plus : on l'annule et on la ressaisit.
- Table `signatures_reception` (inaltérable) ; statut `a_signer` ajouté aux réceptions.

**Écart d'inventaire.** Nouvelle règle `stock.controle_inventaire` (CSCOM : oui) :
- celui qui a compté ne valide pas et seul lui corrige son comptage ; la validation demande le droit `stock.valider_inventaire` (administrateur, président, trésorier) ;
- s'il y a un écart, la justification est obligatoire ; la valeur de l'écart au prix d'achat est calculée et conservée, avec le validateur et la date.

**Corrections faites au passage.**
- La validation d'un inventaire appliquait le stock compté tel quel, ce qui effaçait les ventes faites entre le comptage et la validation. Elle applique maintenant l'écart compté au stock du jour (pour tous les types d'établissement).
- Le modèle `Reception` remplaçait le statut enregistré par « Complète » : une réception annulée n'apparaissait pas comme annulée et pouvait être annulée deux fois.

## Décisions à prendre avant la suite

1. **Rôles de l'ASACO** : décidé le 24 décembre, seuls le **président** et le **trésorier** ont un compte de connexion ; les autres élus sont enregistrés avec leur mandat. La répartition des droits reste à valider par le comité de gestion du site pilote.
2. **Site pilote** et format du rapport mensuel demandé par le district : toujours à obtenir (points ouverts du plan).
