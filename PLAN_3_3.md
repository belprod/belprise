# belprise 3.3 — plan d'action : parcours de l'administration, clôture des révisions, vues vignettes

> Statut : **décisions du 23 décembre 2026**. P0 à P5 réalisées (maquette validée) ; P4 à finir sur les collections, les transferts, le tableau de bord et les révisions ; P6 à venir.
> Point de départ : 3.2.0 publiée (commit `4309d49`). Version visée : **3.3.0** (aucune réinstallation ni opération manuelle).
> Référence : [CAHIER_DES_CHARGES.md](CAHIER_DES_CHARGES.md) §5.1, §5.3, §5.5, §5.7, §5.7 bis, §5.11, §6, §10.6.

## 1. Le changement en une phrase

L'administration **se parcourt plus vite et plus simplement** (client → projet → vidéo → version, avec moins de cartes et de boutons), l'équipe peut **clore les révisions** d'une vidéo terminée, et les pages vidéo du client **tiennent dans l'écran**.

## 2. Décisions

| # | Sujet | Décision |
|---|---|---|
| Q-33-1 | Clôture des révisions | **Décidé** : bouton « Clore les révisions » sur la vidéo (Éditeur, Administrateur), réversible (« Rouvrir les révisions »). Côté client : le lecteur seul (et le téléchargement si la vidéo l'autorise), sans outils de révision, sans anciennes révisions, sans validation ; une ligne discrète « Les révisions de cette vidéo sont closes ». Côté équipe : tout reste visible. **Pas de clôture automatique** quand une version est validée |
| Q-33-2 | Encodage | **Décidé** : le super-administrateur **autorise** l'encodage sur le serveur (quand FFmpeg est présent) ; chaque Administrateur et Éditeur choisit ensuite « Navigateur » ou « Serveur » par un petit sélecteur au-dessus de « Se déconnecter », **Navigateur par défaut**. Sans autorisation, le sélecteur n'apparaît pas |
| Q-33-3 | Refonte | **Décidé** : **maquette d'abord** (fiche client, projet, vidéo et liste), validée avant d'être codée |
| Q-33-4 | Numéro | **3.3** |
| Q-33-5 | Révisions | **Décidé** : la page Révisions s'ouvre sur le filtre **« À faire »** au lieu de « Non lues » (en base, une révision est déjà « À faire » à sa création) |
| Q-33-6 | Clés des liens | **Décidé** : longueur inchangée (10 lettres, environ 46 bits) ; **frein** sur les mauvaises clés : au-delà de 20 adresses de lien inconnues en 10 minutes, la même adresse IP (gardée sous forme d'empreinte) reçoit la 404 neutre sur toutes les adresses de lien pendant 15 minutes, même valides : rien ne distingue une clé juste d'une clé fausse |
| Q-33-8 | Maquette | **Validée le 23 décembre 2026** (maquette interactive, hors dépôt) : **toutes les pages** de l'administration passent dans ce style. **Vue liste par défaut**, bouton « Liste » avant « Vignettes ». Cases à cocher des listes : visibles au survol ou au clavier, toujours visibles dès qu'un élément est coché et sur un écran tactile |
| Q-33-7 | Logos des clients | **Décidé** : affichés plus grands, sur fond blanc ou `#18181B` selon leur contraste, calculé dans le navigateur à partir des pixels (transparence comprise) ; un logo sans transparence garde son propre fond |

## 3. Phases

À la fin de chaque phase : tests (PHP et front), `svelte-check`, démonstration, commit local, **arrêt pour validation**.

### P0 — Cadre et maquette

- Cahier des charges 3.3, `CLAUDE.md`, ce plan.
- **Maquette** de la refonte (P4), à valider.

### P1 — Lecteur et médias

- **Couverture…** : la navigation se fait dans la version de lecture (720p, HLS), fluide même sur une vidéo longue ; l'image choisie est capturée dans le master à la même image, en pleine qualité.
- Route du master dans l'administration : réponses partielles limitées à 8 Mo, comme le lecteur client (cause de la lecture qui « tourne en rond » sur un hébergement mutualisé).
- **Régénérer les miniatures** refait la couverture et la vignette **à l'image choisie** (et non plus à 10 % de la durée), puis la planche.
- **Page vidéo de l'espace client** (lien Client) : le lecteur tient dans l'écran sans défilement, comme le lien Visualisation ; les révisions à côté (ordinateur) ou dessous (téléphone).

### P2 — Révisions

- Clôture des révisions (Q-33-1) : données, routes (refus côté serveur, avec le message « Les révisions de cette vidéo sont closes. », de toute lecture ou écriture de révision et de toute validation d'un client sur une vidéo close ; le téléchargement reste), page client, administration.
- Page Révisions : filtre « À faire » par défaut (Q-33-5).

### P3 — Listes

- Logos des clients (Q-33-7).
- **Vue vignettes** (choix retenu dans le navigateur, **liste par défaut**) : clients, vidéos, vidéos d'un projet.
- **Actions groupées** dans les listes clients, projets et vidéos : cases à cocher, « Archiver » / « Désarchiver ». Pour les vidéos, un récapitulatif avant de confirmer (l'archivage supprime les autres versions et les révisions, §5.13).
- **Bibliothèque du client** : vidéos archivées groupées par projet, comme les vidéos actives.

### P4 — Refonte du parcours (selon la maquette validée)

- Clients, projets, vidéos, collections : moins de cartes, icônes, éléments côte à côte, chemin clair client → projet → vidéo → version.
- Équipe, Page de téléchargement, Mon compte : même principe.
- Captures avant / après sur ordinateur et téléphone.

### P5 — Sécurité et encodage

- Frein sur les mauvaises clés (Q-33-6), avec horloge simulée.
- Encodage par utilisateur (Q-33-2) : autorisation du super-administrateur, choix de chaque utilisateur, valeur par défaut « Navigateur ».

### P6 — Version 3.3.0

- CHANGELOG, site vitrine, démo (instantané sans attributs macOS), livrable. **Publication seulement avec l'accord du responsable.**
