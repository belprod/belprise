# belprise 3.1 — plan d'action : transferts de fichiers

> Statut : **décisions du 22 décembre 2026**. T0 à T5 réalisées (22 décembre 2026, commits locaux). Restent la recette manuelle (navigateurs, téléphone, archive, image Docker) et la publication de la 3.1.0, **uniquement avec votre accord**.
> Point de départ : 3.0.2 en préparation (commit `7960035`). Version visée : **3.1.0**.
> Référence : [CAHIER_DES_CHARGES.md](CAHIER_DES_CHARGES.md) §5.18, et §2.2, §2.3, §3, §4, §5.12, §5.14, §5.16, §6, §7.4, §9, §10.4.

## 1. Le changement en une phrase

Chaque organisation peut **envoyer des fichiers lourds par un simple lien**, qui **expire au bout de 30 jours**, depuis sa propre installation.
- Un espace **« Transferts »** dans l'administration, commun à l'équipe.
- Une **page de téléchargement** aux couleurs de l'organisation : une seule personnalisation, avec un fond au choix (couleur, image ou vidéo) et des liens (site, réseaux sociaux).
- **« Repartir sur 30 jours »** d'un clic, suppression anticipée, régénération du lien.
- Une page **« Ce lien a expiré »**, seule exception à la 404 neutre.

## 2. Décisions

| # | Sujet | Décision |
|---|---|---|
| Q-T1 | Visibilité | Espace commun à l'équipe ; chacun voit tous les transferts, avec leur auteur |
| Q-T2 | Dossiers | Acceptés, arborescence conservée (liste et ZIP) |
| Q-T3 | Lien pendant l'envoi | Non : le lien n'est montré qu'à la fin de l'envoi ; avant, 404 neutre |
| Q-T4 | Envoi par e-mail | Non : belprise génère le lien, l'utilisateur le transmet par ses propres moyens ; aucune adresse de destinataire stockée |
| Q-T5, Q-T14 | Durée | 30 jours ; « Repartir sur 30 jours » à tout moment avant l'échéance, sans limite |
| Q-T6, Q-T12 | E-mails | Chacun choisit dans son compte : premier téléchargement (oui), chaque téléchargement regroupé par heure (non), rappel J-3 si jamais téléchargé (oui), rappel J-3 dans tous les cas (non), expiration (non) |
| Q-T7 | Déclassement | Les transferts sont purgés en premier, du plus ancien au plus récent |
| Q-T8 | Archive | Un fichier : tel quel. Plusieurs : ZIP assemblé à la volée au clic, sans recompression, rien de préparé à l'envoi |
| Q-T9 | Aperçus | Aucun : noms et poids seulement |
| Q-T10 | Lien expiré | Page « Ce lien a expiré » (410) pour un transfert expiré ou supprimé ; 404 neutre pour tout le reste |
| Q-T11 | Fond | Couleur, image ou vidéo ; jusqu'à 8 liens personnalisés avec icônes intégrées |
| Q-T13 | Version | 3.1 |
| Q-T15 | Vidéo sur téléphone | Remplacée par l'image fixe |
| Q-T16 | Vidéo de fond | Envoyée en H.264 jusqu'en 1080p (60 s, 500 Mo au plus) ; belprise prépare la version affichée (H.264, sans son, environ 3 Mbit/s), dans le navigateur ou sur le serveur selon le réglage d'encodage |
| — | Téléchargements | Nombre affiché par transfert et par fichier ; une reprise ne compte pas deux fois ; aucune IP |

## 3. Phases

À la fin de chaque phase : tests (PHP et front), `svelte-check`, démonstration, commit local, **arrêt pour validation**.

### T0 — Cadre (documents seulement)

- Cahier des charges 3.1 : §5.18 et sections touchées.
- `CLAUDE.md` : exception « Ce lien a expiré », règles des fichiers de transfert, tests obligatoires.
- Ce plan.

### T1 — Envoyer un transfert

- **Migration** `0003_transfers.sql` : `transfers`, `transfer_files`, type `transfer` dans `links`, `notification_settings`.
- **Dépôt** : `Repository/Transfers.php`, `Repository/TransferFiles.php`.
- **Envoi** : réutilisation de l'envoi découpé (`UploadsController`, `Repository/Uploads.php`) avec une cible « fichier de transfert » ; reprise, morceau en double, empreinte ; dossiers (chemins relatifs nettoyés) ; 500 fichiers au plus ; quota vérifié au départ ; envoi interrompu effacé à 24 h par la tâche planifiée.
- **Stockage** : `data/transfers/{organisation}/{transfert}/{fichier}`, fichiers nommés par identifiant ; page de téléchargement dans `data/transfers/{organisation}/page/`.
- **Quota** : `Quota.php` compte les transferts ; jauge « Vidéos / Transferts ».
- **API d'administration** : `Controller/Admin/TransfersController.php` (liste, fiche, création, titre, message, mot de passe, désactiver, régénérer, repartir sur 30 jours, supprimer), filtrée par organisation et par rôle.
- **Interface** : entrée « Transferts » dans le menu, liste filtrable, écran « Nouveau transfert » (glisser-déposer, dossiers, progression), fiche, lien montré à la fin.
- **Tests** : contrôle d'accès de chaque route (trois rôles, autre organisation, super-administrateur, sans session) ; envoi, reprise, empreinte invalide ; noms piégés ; quota.

### T2 — Page de téléchargement

- **Routage** `/{clé}` : nouveau type reconnu par `PublicController` et `Security/LinkAccess.php` ; mot de passe comme les autres liens.
- **Fichiers servis** : URL signée (`MediaSigner`), Range, `attachment` (RFC 6266), `nosniff`, `X-Sendfile` si configuré.
- **ZIP à la volée** : `Export/ZipStream.php`, sans compression (méthode « stored »), descripteurs de données, ZIP64, noms UTF-8 ; aucun fichier temporaire, aucune extension PHP.
- **Compteur** : un téléchargement qui commence au début du fichier ; le ZIP compte pour le transfert et pour chaque fichier ; aucune IP.
- **Page « Ce lien a expiré »** (410) : transfert expiré ou supprimé, trace présente ; 404 neutre pour clé fausse, ancienne clé, lien désactivé, envoi en cours, trace effacée.
- **Interface** : page Svelte publique (panneau, liste, boutons, « Disponible jusqu'au »), utilisable sur téléphone, d'abord avec les couleurs de l'organisation.
- **Tests** : ZIP valide (contrôle de l'archive produite), ZIP64 avec un fichier creux, noms accentués, arborescence ; en-têtes ; Range ; 410 contre 404 ; compteur.

### T3 — Personnalisation

- **Tables** `transfer_pages`, `transfer_page_links` (créées par `0003_transfers.sql`).
- **Réglages → Page de téléchargement** (Administrateur) : logo, couleurs avec contrôle de contraste, fond couleur / image / vidéo, texte d'accueil, 8 liens ordonnés, aperçu en direct (ordinateur et téléphone).
- **Image de fond** : JPEG ou WebP, 10 Mo, type vérifié par le contenu.
- **Vidéo de fond** :
  - vérification dans le navigateur (`mp4box.js`) : H.264, 1080p, 60 s et 500 Mo au plus ;
  - préparation de la version affichée (H.264 MP4, sans son, environ 3 Mbit/s, `faststart`) selon le réglage d'encodage : mediabunny dans le navigateur, ou FFmpeg par la tâche planifiée (`ServerEncoder`, file `encode_jobs` élargie) ;
  - image fixe (première image ou choisie) ; fichier envoyé effacé après réussite seulement ; fond précédent gardé d'ici là.
- **Page** : fond vidéo muet en boucle, bouton pause, image fixe sur téléphone, en « économie de données » et avec `prefers-reduced-motion` ; liens avec icônes SVG intégrées, `noopener noreferrer`.
- **Tests** : validation des fichiers et des liens (`https://` seulement) ; préparation sur le serveur avec un faux FFmpeg (réussite, échec, coupure, verrou) ; aucune requête tierce.

### T4 — Expiration, e-mails, déclassement

- **Tâche planifiée** (`cron.php`, `Lifecycle/TransferExpiry.php`) : à l'échéance, lien désactivé, fichiers effacés, trace gardée 90 jours puis effacée ; journal ; `--dry-run` ; jamais plus que prévu ; cohérence fichiers / base.
- **E-mails** (`mail()`, texte et HTML simple) et réglages « Mon compte → E-mails » : premier téléchargement, chaque téléchargement regroupé par heure, rappels J-3, expiration ; liens vers la fiche, jamais vers le transfert ; aucun e-mail en mode démo.
- **Déclassement** (`Lifecycle/Downgrade.php`) : transferts purgés en premier.
- **Suppression d'organisation** : transferts compris.
- **Tests** avec horloge simulée : J0, J+29, J+30, `--dry-run`, prolongation à J+28 (échéance J+58), refus après l'échéance, 90 jours de trace ; rappel J-3 envoyé une seule fois ; regroupement horaire ; ordre de purge.

### T5 — Démo, site, recette, publication

- **Démo** : transfert d'exemple (fichiers légers) et page personnalisée dans le jeu de démonstration ; refus de tout envoi (interface et API) ; remise à zéro.
- **Site vitrine** : fonction présentée sur l'accueil ; documentation.
- **Documentation** : `DEPLOIEMENT.md` (place disque, tâche planifiée), modèles de mentions légales (responsabilité des fichiers envoyés), `CHANGELOG.md`.
- **Recette** sur l'archive et l'image Docker : envoi d'un dossier de plus de 4 Go, téléchargement sur téléphone, ZIP, expiration simulée, vidéo de fond préparée dans le navigateur et sur le serveur ; `verifier-production.sh` étendu (page de transfert : en-têtes, 404, 410).
- **Publication** : 3.1.0, **uniquement avec votre accord** (push, étiquette, image).

## 4. Risques

- **Disque de l'exploitant** : des transferts de plusieurs dizaines de Go remplissent vite un hébergement mutualisé. Le quota et l'expiration à 30 jours bornent le risque, mais « Repartir sur 30 jours » sans limite peut le prolonger. À rappeler dans la documentation.
- **Bande passante** : chaque téléchargement passe par PHP. Sur un mutualisé, `X-Sendfile` est rarement disponible. Les envois en morceaux et la lecture par blocs le rendent supportable, mais c'est à mesurer à la recette.
- **Contenus illicites ou malveillants** : belprise n'analyse rien. La responsabilité de l'organisation et de l'exploitant est écrite dans les modèles de mentions légales.
- **ZIP à la volée** : une coupure oblige à relancer l'archive. Le téléchargement fichier par fichier reste reprenable.
- **Exception à la 404 neutre** : elle confirme qu'un transfert a existé, mais seulement à qui avait déjà la clé. Elle ne montre aucun contenu et ne dure que 90 jours.
- **Périmètre** : aucune fonction de revue en 3.1. Les propositions de revue de la V4 (avis de révisions, impression, annotation) passent en 3.2 au plus tôt.

## 5. Ordre

T0 → T1 → T2 → T3 → T4 → T5

- T3 peut commencer après T2.
- T4 dépend de T1 pour les données, pas de T3.
