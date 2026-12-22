# belprise 3.2 — plan d'action : avis des révisions, marqueurs Premiere, menu sur téléphone

> Statut : **décisions du 22 décembre 2026**. P0 à P4 réalisées (22 décembre 2026), avec la qualité automatique, la correction du timecode du 720p et l’audit de l’interface ; publication de la 3.2.0 en attente de l’accord du responsable.
> Point de départ : 3.1.0 publiée (commit `5efed26`). Version visée : **3.2.0** (aucune réinstallation ni opération manuelle).
> Référence : [CAHIER_DES_CHARGES.md](CAHIER_DES_CHARGES.md) §5.6, §5.7, §5.14, §7.4, §9, §10.5. Proposition d'origine : `interne/PROPOSITION_V4.md`.

## 1. Le changement en une phrase

L'équipe **apprend par e-mail ce que ses clients ont écrit ou validé**, le monteur **importe les révisions dans Premiere Pro** comme il le fait déjà dans DaVinci Resolve, et l'administration **se consulte confortablement sur téléphone**.

- **Avis par e-mail des révisions** : un e-mail regroupé, une heure après (ou une fois par jour), quand un client écrit une révision ou une réponse, ou valide une version.
- **Export Premiere** : à côté de l'EDL pour Resolve, un fichier **XML** (format Final Cut Pro 7, que Premiere importe) qui porte les révisions en marqueurs.
- **Menu repliable** : sur téléphone, le menu de l'administration se replie derrière un bouton au lieu d'occuper quatre lignes avant le contenu.

## 2. Décisions

| # | Sujet | Décision |
|---|---|---|
| Q-V4-1 | Périmètre | Avis par e-mail des révisions, export Premiere, menu repliable. **Version imprimable et annotation sur l'image : non** (restent au §9) |
| Q-V4-2 | Premiere | **Oui, en XML** (Final Cut Pro 7). Essai du 22 décembre 2026 : Premiere n'importe pas les marqueurs d'une EDL. Essai réel dans Premiere obligatoire avant publication |
| Q-V4-3, Q-V4-4 | Client : imprimer, dessiner | Sans objet en 3.2. Si ces fonctions reviennent un jour : **équipe seulement** |
| Q-V4-5 | Rythme des avis | **Groupé, une heure après** (par défaut) : l'e-mail part une heure après la première révision non signalée et regroupe tout ce qui a suivi ; au choix : une fois par jour, jamais |
| Q-V4-6 | Numéro | **3.2** |
| Q-32-1 | Qui reçoit les avis | **Décidé** : Administrateur et Éditeurs, actifs par défaut. **Lecteurs : jamais** (le réglage ne leur est pas proposé) |
| Q-32-2 | Ce qui déclenche un avis | **Décidé** : ce que fait **un client** (révision, réponse, validation). Pas ce que fait l'équipe, ni les nouvelles versions |
| Q-32-3 | Contenu et rythme de l'e-mail | **Décidé** : groupé, une heure après la première activité non signalée. Contenu : par vidéo, le nombre de révisions, de réponses et de validations, et l'extrait (120 caractères) des trois premières révisions ; lien vers la page de la vidéo dans l'administration, jamais vers un lien client |
| Q-32-4 | Une fois par jour | **[À décider]** proposé : au premier passage de la tâche planifiée après 8 h (heure de Paris), avec ce qui s'est passé depuis la veille |

## 3. Phases

À la fin de chaque phase : tests (PHP et front), `svelte-check`, démonstration, commit local, **arrêt pour validation**.

### P0 — Cadre (documents seulement)

- Cahier des charges 3.2 : §5.6, §5.7, §5.14, §7.4, §9, §10.5. `CLAUDE.md` (méthode, tests obligatoires). Ce plan.

### P1 — Avis par e-mail des révisions

- **Données** : `notification_settings` reçoit le réglage `revisions` (`hourly`, `daily` ou `off`) ; chaque utilisateur garde la dernière activité qui lui a été signalée. Pas de file d'attente : la table `activity`, qui enregistre déjà révisions, réponses et validations, sert de source.
- **Activer** ne rattrape pas le passé : on part de la dernière activité existante.
- **Tâche planifiée** : pour chaque Administrateur et Éditeur, les activités de clients de son organisation depuis son dernier avis, hors vidéos supprimées ; l'e-mail part quand la plus ancienne a au moins une heure (ou, au rythme « une fois par jour », au premier passage après 8 h) et regroupe tout, par vidéo ; jamais en mode démo ; `--dry-run` liste sans envoyer.
- **Interface** : « Mon compte → E-mails », une section « Révisions de vos clients » avec le rythme (absente pour un Lecteur).
- **Tests** : horloge simulée (rien avant une heure, un seul e-mail groupé après, un par jour à 8 h, rien quand c'est désactivé, rien pour un Lecteur, rien pour ce que fait l'équipe, rien pour une autre organisation), contenu sans lien client, aucun envoi en mode démo.

### P2 — Export Premiere (XML)

- Bouton « Premiere (XML) » à côté de l'export EDL, avec le même filtre (toutes / seulement « À faire »), pour l'équipe seulement.
- Fichier `{n°}_{titre}_V{x}_marqueurs.xml` : une séquence au format FCP 7 (`xmeml`), à la cadence et au timecode de départ de la version, dont les marqueurs portent `{Auteur} : {révision}`, l'instant ou la plage, et le statut dans le texte (« [À faire] », « [Fait] », « [Refusé] »). Les couleurs ne sont pas garanties à l'import.
- **Tests** : comparaison avec un fichier de référence (25, 23,976 et 29,97 drop-frame), caractères spéciaux échappés, contrôle d'accès par rôle.
- **Essai réel** dans Premiere Pro (par vous) avant la publication ; ajustement du format si besoin.

### P3 — Menu repliable sur téléphone

- Sous 900 px : une barre avec le logo, le badge des révisions non lues et un bouton « Menu » ; le menu s'ouvre par-dessus le contenu et se referme après un choix, avec Échap ou en touchant à côté.
- Accessibilité : `aria-expanded`, focus sur le premier lien à l'ouverture et retour au bouton à la fermeture, cibles de 44 px.
- Ordinateur et tablette en paysage : rien ne change.
- **Vérification** dans un vrai navigateur (Playwright), sur téléphone et sur ordinateur.

### P4 — Démo, site, recette, publication

- Démo : le menu et l'export Premiere y fonctionnent ; aucun e-mail (déjà le cas).
- Site vitrine : export Premiere cité avec Resolve ; avis par e-mail.
- `CHANGELOG.md` (3.2.0), documentation de l'export.
- Publication 3.2.0 **uniquement avec votre accord** (push, étiquette, image).

## 4. Risques

- **Format Premiere** : FCP 7 XML est ancien et Premiere l'importe en créant une séquence ; la façon dont le monteur récupère les marqueurs dans sa propre séquence est à vérifier à l'essai. Sans essai concluant, l'export n'est pas publié.
- **Avis par e-mail sur un mutualisé** : la tâche planifiée tourne une fois par heure sans encodage serveur, ce qui fixe le rythme le plus rapide. Volume faible (un e-mail par personne et par heure au plus), mais à surveiller pour la réputation d'envoi (SPF, DKIM).
- **Confidentialité** : l'e-mail sort du serveur ; il ne contient qu'un extrait des révisions et aucun lien client.

## 5. Ordre

P0 → P1 → P2 → P3 → P4
