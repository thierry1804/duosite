# Spécification fonctionnelle : devis direct Duo Import MDG

Dec 13, 2026 · @FangYin Wei

Le site garde son parcours de recherche actuel et gagne un second parcours sur la page de devis, la commande directe, pour les clients qui ont déjà choisi leur article sur 1688, Taobao ou Pinduoduo.

La page **Passer commande** (code produit catalogue, vérification, couleur, quantité, validation) est **hors scope** : elle reste telle qu'elle est, sans modification.

## Contexte et objectifs

Le site duoimport.mg propose aujourd'hui un seul formulaire de devis, pensé pour les clients qui ne savent pas encore quoi importer. L'équipe cherche alors les modèles, tailles, couleurs et poids, puis le client choisit.

Beaucoup de clients ont déjà trouvé leur fournisseur et leur article sur 1688, Taobao ou Pinduoduo, avec la couleur et la pointure voulues. Pour eux, le parcours actuel ajoute des allers-retours et un travail de recherche inutiles.

Objectifs de la commande directe :

- Ramener le traitement à un seul devis final pour les clients qui savent ce qu'ils veulent.
- Supprimer la recherche de modèles côté administration pour ces clients.
- Garder le parcours actuel pour les clients qui ont besoin d'être guidés.
- Limiter les erreurs de couleur, de taille et de quantité en les capturant dès la demande.

## Parcours actuel : demande de devis avec recherche

1. Le client envoie une photo de l'article (obligatoire), choisit un type de produit, décrit l'article (des liens 1688, Pinduoduo ou Taobao sont possibles mais facultatifs), indique un montant en MGA et la quantité.
2. L'administration reçoit la demande et cherche les modèles disponibles, avec leurs tailles ou pointures, leurs couleurs et le poids de chaque article.
3. L'administration envoie ce premier devis au client, en ligne et en PDF, sous 24 à 72 heures.
4. Le client renvoie ses choix : quels articles, quelle couleur, quelle taille, quelle quantité.
5. L'administration envoie la version finale du devis.
6. Le client accepte et paie les articles et la commission, puis viennent l'achat, le contrôle, la traversée et la remise du colis.

Ce parcours demande deux envois de l'équipe et une réponse intermédiaire du client avant le devis final.

## Nouveau parcours : la commande directe

La page de devis commence par un écran à deux choix, présentés comme deux grandes cartes :

- **Je cherche un produit, aidez-moi** : le parcours actuel, inchangé.
- **J'ai déjà trouvé mon article** sur 1688, Taobao ou Pinduoduo : le nouveau parcours.

Étapes de la commande directe :

1. Le client choisit la carte « J'ai déjà trouvé mon article ».
2. Il ajoute un ou plusieurs articles : lien, capture d'écran, lignes de variantes (couleur, taille, quantité), prix affiché en yuans, note.
3. Il choisit les services et le mode de transport, ou demande conseil, puis renseigne ses coordonnées.
4. Il envoie la demande et reçoit un accusé de réception avec un accès au suivi de devis existant.
5. L'administration vérifie chaque article et envoie un seul devis final.
6. Le client accepte ou refuse le devis en ligne, puis paie par Mobile Money en cas d'acceptation.

|  | Recherche (actuel) | Commande directe |
| --- | --- | --- |
| Qui choisit modèle, couleur et taille | Le client, après la recherche de l'équipe | Le client, avant l'envoi |
| Envois de l'administration avant paiement | 2 (devis de recherche, puis version finale) | 1 (devis final) |
| Recherche de modèles par l'équipe | Oui | Non, vérification seulement |

## Formulaire de commande directe

Chaque article se remplit une fois, puis se décline en lignes de variantes. Le client peut ajouter, dupliquer ou supprimer un article, et ajouter ou supprimer une ligne de variante.

**Par article**

| Champ | Type | Obligatoire | Règle et aide affichée |
| --- | --- | --- | --- |
| Lien du produit | Texte | Oui | Accepte les liens 1688, Taobao et Pinduoduo, les liens courts et les codes partagés |
| Capture d'écran de la page | Image | Conditionnelle | Obligatoire si le client colle un lien court ou un code partagé ; sinon recommandée. Doit montrer la variante choisie et le prix |
| Nom de la variante | Texte | Non | Recopié tel qu'il apparaît sur l'application |
| Prix unitaire affiché (yuans) | Nombre | Recommandé | Sert à repérer un changement de prix |
| Si indisponible | Choix | Oui | Remplacer par une variante proche, annuler la ligne, ou me contacter (valeur par défaut) |
| Note | Texte libre | Non | Précisions pour l'équipe |

**Par ligne de variante** (une ligne par combinaison couleur et taille)

| Champ | Type | Obligatoire | Règle et aide affichée |
| --- | --- | --- | --- |
| Couleur | Texte | Oui si l'article en a | Telle qu'affichée sur l'application |
| Taille ou pointure | Texte | Oui si l'article en a | Telle qu'affichée sur l'application |
| Quantité | Nombre entier | Oui | Au moins 1 |

**Pour toute la demande**

| Champ | Type | Obligatoire | Règle et aide affichée |
| --- | --- | --- | --- |
| Services souhaités | Cases | Oui | Sourcing et négociation avec les fournisseurs ; logistique, transport, dédouanement et livraison |
| Mode de transport | Choix | Oui | Aérien express, aérien normal, aérien batterie, maritime, ou « Conseillez-moi » |
| Poids ou dimensions estimés | Texte | Non | Aide l'estimation du transport |
| Nom, téléphone ou WhatsApp, e-mail | Texte | Oui | Coordonnées du client |
| Comment avez-vous connu Duo Import MDG | Liste | Non | Recherche Google, réseaux sociaux, recommandation, autre |
| Politique de confidentialité | Case | Oui | Lien vers la politique existante |

## Règles de gestion

- Le prix n'est garanti qu'au paiement, car les tarifs en Chine évoluent. Cette règle, déjà affichée sur le site, est rappelée dans le formulaire et dans le devis final.
- Si le prix en yuans saisi par le client diffère du prix actuel, le devis final indique l'écart.
- Si une variante est indisponible, l'administration applique le choix « Si indisponible » du client. Par défaut, elle le contacte.
- Si le fournisseur impose une quantité minimale, le devis la mentionne. Si elle n'est pas atteinte, l'administration propose un ajustement au client.
- Un lien illisible ou expiré est signalé au client, qui renvoie une capture d'écran.
- Les frais de service (commission, transport, dédouanement) sont calculés sur le devis final, selon les tarifs publiés sur la page Tarifs.
- Les 2 articles gratuits se comptent **par lien produit** (un `QuoteItem` = un article), pas par ligne de variante.
- Le client voit une estimation indicative en ariary avant d'envoyer (taux **live**, commission, transport), sans engagement. Le devis final reste la référence.
- Le devis final est valable **7 jours**. Passé ce délai, le statut passe à expiré et le client doit demander une nouvelle vérification.

## Côté administration

1. **Réception** : la demande apparaît dans la liste avec une étiquette « Commande directe », distincte des demandes de recherche.
2. **Lecture** : chaque article s'affiche avec son lien cliquable, sa capture et son tableau de variantes, sans ressaisie.
3. **Vérification** : l'équipe contrôle la disponibilité, le prix actuel, le minimum du fournisseur, le poids et le coût de transport en Chine.
4. **Devis final unique** : prix par ligne, commission, transport estimé, remarques sur les variantes indisponibles. Il est consultable en ligne et téléchargeable en PDF.
5. **Suivi** : le client suit l'avancement sur la page de suivi de devis existante. Statuts proposés : reçue, en vérification, devis envoyé, accepté, refusé, expiré (après 7 jours sans acceptation).
6. **Après acceptation** : le client paie articles et commission, puis le déroulement existant reprend (achat, contrôle, traversée, remise).

## Corrections du site actuel

Constats faits sur la page d'accueil et la page de devis le 13 décembre 2026.

| Page | Constat | Correction demandée |
| --- | --- | --- |
| Devis | Le formulaire affiche « Demandes de devis temporairement indisponibles » et le bouton « Envoi indisponible » | Placer le message en tête avec la date de réouverture et un bouton WhatsApp, ou masquer le formulaire pendant la fermeture |
| Devis | « Des frais de 0 Ar s'appliquent aux articles au-delà des 2 gratuits » | Indiquer le montant réel, ou dire simplement que les articles sont gratuits |
| Devis | « Il vous en reste 2 » apparaît sans expliquer de quel compte il s'agit | Expliquer le compte, ou masquer la phrase pour un visiteur non connecté |
| Devis | Le récapitulatif affiche « Article sans type gratuit » | Remplacer par « Article 1 : à compléter » |
| Devis | « Modes et accessoires » dans la liste, « Mode et accessoires » sur l'accueil | Harmoniser l'intitulé |
| Devis | Pas de choix « Autre » dans les types de produits ; outils et matériel industriel absents | Ajouter « Autre » et les catégories citées sur l'accueil |
| Devis | Formulaire long sans indication de progression | Afficher « Étape 1 sur 3 » |
| Devis | Quatre modes de transport sans aide au choix | Ajouter « Conseillez-moi dans le devis » |
| Accueil | « Demander un devis » et « Passer commande » côte à côte | Aucune modification de « Passer commande » ni de son bouton ; le nouveau parcours vit uniquement sous « Demander un devis » |
| Accueil | Actualités : publications de 2024, puis mai 2026 | Alimenter régulièrement, ou ne garder que les publications récentes |
| Accueil | Jours de retrait spéciaux annoncés sur Facebook, absents des horaires | Centraliser les horaires et jours de retrait sur le site |
| Accueil | Témoignages en texte seulement | Ajouter des photos de colis reçus et de contrôles qualité |
| Site | Pages en français, vidéos Facebook en malgache | Prévoir un résumé ou une version en malgache |

## Risques et cas particuliers

| Risque | Réponse prévue |
| --- | --- |
| Le prix ou le stock change sur l'application avant l'achat | Rappel de la règle « prix garanti au paiement » dans le formulaire ; prix affiché en yuans saisi par le client pour repérer l'écart |
| Une variante est en rupture | Choix « Si indisponible » renseigné à l'avance |
| Le client colle un code partagé ou un lien court | Formats acceptés et aide affichée ; capture d'écran en secours |
| Le fournisseur impose une quantité minimale | Mention dans le devis final et proposition d'ajustement |
| Le client ne voit que le prix en yuans | Estimation indicative en ariary (taux live) avant l'envoi |
| Confusion entre « Passer commande » (catalogue) et la commande directe (devis 1688/Taobao/PDD) | Ne pas toucher à « Passer commande » ; le parcours direct s’ajoute seulement sur la page devis |
| Lien expiré, lien court, code partagé ou page en chinois illisible | Capture obligatoire pour lien court / code ; sinon recommandée |

## Décisions tranchées

| # | Sujet | Décision | Date |
| --- | --- | --- | --- |
| 1 | « Passer commande » | Ne pas y toucher ; page catalogue inchangée. La commande directe = uniquement le nouveau parcours sur la page devis | 13 déc. 2026 |
| 2 | Fermeture actuelle des devis | Reporté — hors scope pour le moment | — |
| 3 | 2 articles gratuits | Par lien produit (`QuoteItem`) | 13 déc. 2026 |
| 4 | Capture d'écran | Obligatoire si lien court ou code partagé ; sinon recommandée | 13 déc. 2026 |
| 5 | Estimation en ariary | Oui, avec taux de change live | 13 déc. 2026 |
| 6 | Validité du devis final | 7 jours | 13 déc. 2026 |

## Questions encore ouvertes

- Source du taux live pour l'estimation (API, fournisseur interne, fréquence de rafraîchissement) ?
- Lien hors 1688 / Taobao / Pinduoduo : refuser, warning, ou case « Autre » ?
- Devis partiel si un article est OK et un autre KO ?

## Ordre de mise en oeuvre proposé

1. Corriger la phrase « 0 Ar » sur la page devis (sans toucher à la fermeture des devis ni à « Passer commande »).
2. Ajouter l'écran de choix à deux parcours sur la page de devis.
3. Construire le formulaire de commande directe : liens, captures conditionnelles, tableau de variantes, compte gratuit par lien produit.
4. Mettre en place la vue structurée côté administration, le devis final unique et l'expiration à 7 jours.
5. Brancher l'estimation en ariary au taux live.
6. Version malgache et preuves visuelles (phase suivante).
