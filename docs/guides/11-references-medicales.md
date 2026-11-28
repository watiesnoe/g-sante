# 11 — Références médicales (guides et fiches de synthèse)

Menus : **Guide des médicaments**, **Guide clinique**, **Fiches de synthèse**. Accessibles au personnel soignant (médecin, infirmier, sage-femme, pharmacien…), selon le rôle.

> **Aide à la décision, pas un substitut au jugement clinique.** Avant toute prescription, vérifiez la page d'origine, le protocole national (PNLP, PNLT, PTME…) et l'état du patient : poids, âge, grossesse, allergies, fonction rénale.

## Guide des médicaments

Le guide reprend, fiche par fiche, le guide MSF « Médicaments essentiels ». Chaque fiche indique la page d'origine du guide.

### Chercher un médicament

1. **Guide des médicaments** : la liste des fiches, avec en haut le nombre total et le nombre de fiches validées par votre établissement.
2. Tapez un nom ou une indication (ex. *amoxicilline*, *paludisme*), puis filtrez si besoin par **voie** (orale, injectable, perfusion, vaccins, usage externe) ou par **état** :
   - **Validées par mon établissement** ;
   - **À valider** ;
   - **Déconseillés** : médicaments dangereux, obsolètes ou inefficaces selon la source.
3. Cliquez sur une fiche pour lire : action thérapeutique, indications, présentation, posologie (tableaux par âge et poids), durée, contre-indications et précautions, remarques, conservation.

Un triangle orange à côté du nom signale un **avertissement** dans la fiche : lisez-le.

### Valider une fiche pour votre établissement (médecin, pharmacien)

Une fiche **« À valider »** a été importée automatiquement et n'a pas encore été relue chez vous.

1. Ouvrez la fiche et comparez-la avec la page indiquée du guide papier.
2. Si elle est juste, ajoutez au besoin un commentaire (ex. *conforme à la page 45*), puis cliquez **« J'ai relu cette fiche : la valider »**.
3. La fiche passe **« Validée »**, avec votre nom et la date. **Retirer la validation** la remet « à valider ».

La validation ne vaut que pour **votre établissement**. Si le contenu de la fiche change plus tard, la validation tombe d'elle-même et la fiche redevient « à valider ».

### Corriger une fiche (médecin, pharmacien)

1. Sur la fiche, cliquez **Modifier la fiche**.
2. Corrigez les rubriques. Dans la posologie, gardez l'alignement des colonnes des tableaux.
3. **Enregistrer**.

Attention : le guide est **commun à tous les établissements**. Votre correction s'applique partout, et la fiche redevient « à valider » dans chaque établissement, y compris le vôtre. Chaque modification est conservée dans le journal d'audit (auteur, date, avant / après).

### Relier le stock au guide (gestionnaire de stock, pharmacien)

Dans la fiche, l'encadré **Dans votre stock** montre les produits de votre stock reliés à cette fiche. Sous **Produits qui pourraient correspondre**, cliquez **Relier** pour rattacher un produit ; l'icône de chaîne brisée le détache. Un produit relié affiche sa fiche depuis le stock et les ordonnances.

## Guide clinique

Pour chaque maladie : symptômes, signes de gravité, examens, traitements et prévention.

1. **Guide clinique** : cherchez une maladie ou un **symptôme** (ex. *toux*, *convulsions*), ou choisissez un **chapitre**.
2. Ouvrez la maladie. Dans le traitement, le lien **Fiche** ouvre directement la fiche du médicament dans le Guide des médicaments.
3. L'onglet **Fiches Berrebi (2005)** donne accès à un second ouvrage de référence, plus ancien : vérifiez que ses recommandations sont toujours d'actualité.

## Fiches de synthèse

Une fiche de synthèse est la conduite à tenir **propre à votre établissement**, « du symptôme à la prescription » (ex. *Douleur thoracique aiguë*).

### Rédiger une fiche (médecin, sage-femme…)

1. **Fiches de synthèse → Nouvelle fiche** : titre, spécialité, pathologie liée, motif de consultation ou symptôme.
2. Remplissez les rubriques, ajoutez les médicaments (avec leur place dans la stratégie : 1re intention, si allergie…) et les références (ouvrage, page, à quoi elle sert).
3. **Enregistrer le brouillon** pour y revenir plus tard, ou **Soumettre à validation**.

### Valider une fiche (médecin)

Une fiche soumise est **« À valider »**. Elle doit être validée par **un autre médecin que son auteur**. Une fois validée, elle devient une référence de l'établissement.

Toute modification d'une fiche validée la renvoie en validation.

| Statut | Signification |
|---|---|
| Brouillon | En cours de rédaction, visible seulement par son auteur |
| À valider | Soumise, en attente de relecture par un autre médecin |
| Validée | Référence de l'établissement |

## Questions fréquentes

- **Le guide affiche « 0 fiches ».** Le guide des médicaments n'a pas encore été importé sur le serveur : prévenez l'administrateur. Il lance sur le serveur `php artisan referentiel:importer-msf "chemin/du/guide-msf.pdf"`.
- **Je ne vois pas le bouton « Valider » ou « Modifier ».** Seuls les médecins et pharmaciens y ont droit.
- **Une fiche validée est redevenue « à valider ».** Son contenu a été modifié (par une correction ou une nouvelle édition du guide) : relisez-la et validez-la de nouveau.
