# PédaPilot — Mon tableau de pilotage pédagogique

*PedaPilot — Teaching dashboard for Moodle* · composant `report_coursedash` · version 0.16.0
Conçu par l'équipe technique de l'Université Virtuelle de Tunis (UVT).

> **PédaPilot** : l'enseignant·e pilote son cours d'un seul coup d'œil — assiduité, devoirs,
> résultats, travaux à corriger et étudiants à suivre.

Plugin de rapport Moodle qui offre à l'enseignant, dans chaque cours, un tableau de bord
de suivi de ses étudiants : accès, consultations, contributions, achèvement, devoirs,
notes, et repérage automatique des étudiants à suivre.

## Installation

1. Copier le dossier `coursedash` dans `report/` de Moodle
   (à partir de Moodle 5.1 : `public/report/coursedash`).
2. Se connecter en administrateur et lancer la mise à jour de la base.
3. Régler les seuils dans Administration du site > Plugins > Rapports > PédaPilot.

Le tableau de bord apparaît dans chaque cours, dans le menu « Plus », sous le nom « PédaPilot ».

Le nom technique du composant reste `report_coursedash` : une plateforme déjà équipée se met
à jour sans perdre ses données (récompenses, réglages, historique des messages).

## Nouveautés 0.16.0

- Nouveau nom : **PédaPilot** (anglais : *PedaPilot*).
- Le nom de l'enseignant·e (ou des enseignant·e·s) du cours s'affiche au-dessus du titre
  « Mon tableau de pilotage pédagogique ». Il s'appuie sur les « contacts de cours » de la
  plateforme (Administration du site > Présentation > Cours > Contacts de cours, rôle
  « Enseignant » par défaut).

## Contenu (9 sections, dans l'ordre)

1. **Vue d'ensemble** : effectif, contenu du cours, répartition filles / garçons et comparaison (actifs, achèvement, remise, note).
2. **Assiduité et engagement** : actifs / inactifs sur la période / jamais connectés, étudiants actifs par jour, semaine ou mois, consultations, activités ouvertes, carte de chaleur jour × heure, activités les plus ouvertes et jamais ouvertes.
3. **Progression** : achèvement moyen et médian, cours achevé, étudiants en retard, répartition par niveau.
4. **Devoirs** : taux de remise, remis à temps, en retard, non remis, état par devoir.
5. **Résultats** : moyenne, médiane, écart-type, taux de réussite (seuil « Note pour passer » du cours, sinon 50 %), histogramme.
6. **Classements** : 5 plus actifs, 5 meilleures notes, avec un bouton « Récompenser ».
7. **Activités à corriger** : devoirs à corriger, tentatives de test à noter, discussions de forum sans réponse d'un enseignant (90 derniers jours), du plus ancien au plus récent, avec lien direct vers la correction.
8. **Étudiants à suivre** : signaux d'alerte, message direct.
9. **Détail par étudiant** : tableau triable, recherche, filtres.

Menu Période (7, 30, 90 derniers jours, depuis le début du cours, dates personnalisées) ; regroupement automatique par jour, semaine ou mois. En haut : « Télécharger » (tableau des étudiants en CSV, Excel, HTML, PDF, ODS… avec l'export standard de Moodle) et « Imprimer » (imprime uniquement le rapport, sans les menus de Moodle). Barre de navigation entre sections, chiffres et graphiques animés à l'affichage (désactivé si l'utilisateur a demandé moins d'animations).

## Filles / garçons

Ordre de priorité : champ de profil choisi dans les réglages, puis estimation d'après le prénom
(prénoms arabes en écriture latine et arabe, prénoms français fréquents). Les prénoms mixtes
restent « indéterminés ». Les résultats ne sont affichés qu'en totaux. Des prénoms peuvent être
ajoutés dans les réglages.

## Sources de données

`user_lastaccess`, `logstore_standard_log`, `course_modules_completion`, `course_completions`,
`assign_submission`, `assign_user_flags`, `grade_grades`. Les « étudiants » sont les inscrits
actifs ayant un rôle déclaré dans le paramètre du site « Rôles évalués » (gradebookroles).

## JavaScript

`amd/build/dashboard.min.js` est une version construite à la main pour un fonctionnement immédiat.
Dans un environnement de développement, régénérer avec `npx grunt amd --root=report/coursedash`.

## Limites de cette version 0.1

- Remises de devoirs en équipe et dérogations (overrides) de dates non prises en compte (les prolongations individuelles le sont).
- Les journaux sont lus en direct : sur de très gros cours, prévoir une tâche planifiée d'agrégation et un cache MUC.
- La période « depuis le début du cours » est limitée à un an pour les graphiques.

## Récompenses

Dans les classements, le bouton « Récompenser » ouvre une petite fenêtre : titre, image
(facultative, un trophée sinon) et message. La récompense est envoyée tout de suite : notification
à l'étudiant (fenêtre Moodle et e-mail selon ses préférences) et page « Mes récompenses » dans le
cours (menu Plus). L'enseignant retrouve toutes les récompenses du cours et peut en supprimer.
Ce ne sont pas des badges Moodle (pas d'Open Badge ni de Backpack) : aucun paramétrage nécessaire.

## Classement visible des étudiants (0.11.0)

Page « Classement » (menu Plus du cours) : top 5 des étudiants les plus actifs (activités ouvertes, puis
contributions, puis consultations, depuis le début du cours, un an au maximum) et rang personnel de chaque
étudiant (« 7 sur 24 »). Les notes ne sont volontairement pas utilisées.

- **Désactivé par défaut dans chaque cours.** Un enseignant pouvant modifier le cours l'active depuis la section
  « Classements » du tableau de pilotage (lien « Classement affiché aux étudiants ») ou directement sur la page.
- L'administrateur peut tout désactiver (réglage « Classement visible des étudiants »).
- Chaque étudiant peut **masquer son nom** aux autres (« Étudiant anonyme ») ; il voit toujours son rang.
  Les enseignants voient tous les noms. Préférence enregistrée dans les préférences utilisateur (export / effacement RGPD gérés).
- Nouvelle capacité `report/coursedash:viewranking` (accordée aux étudiants par défaut). Les groupes séparés sont respectés.
- Après installation : mise à jour de la base (version 2026110300) pour enregistrer la capacité.

## Tableau de bord étudiant et récompenses automatiques (0.12.0)

### « Mon tableau de bord » (menu Plus du cours, pour chaque étudiant)

- **En haut** : mon rang dans le classement d'engagement (si l'enseignant l'a activé), mon achèvement du cours
  avec la moyenne de la classe, activités ouvertes, nombre de récompenses, et une phrase d'encouragement.
- **Ma progression** : mon achèvement comparé à la moyenne de la classe, mes prochaines activités à achever (avec lien).
- **Mon activité** : consultations, contributions, jours actifs sur 30 jours, dernier accès, graphique de mon activité
  par semaine (10 semaines) comparée à la moyenne de la classe.
- **Mes devoirs** : à rendre (le plus proche en premier), non remis, remis / remis en retard.
- **Classement** : top 5 et mon rang (mêmes règles que la page Classement, nom masquable).
- **Mes récompenses** : dernières récompenses reçues et règles automatiques du cours.

Les notes ne sont pas affichées (le carnet de notes le fait déjà, avec ses propres règles de visibilité).
L'enseignant peut ouvrir le tableau de bord d'un étudiant depuis « Détail par étudiant » (icône tableau de bord).
Nouvelle capacité `report/coursedash:viewown` (accordée aux étudiants).

### Récompenses automatiques (Classements > « Récompenses automatiques »)

Toutes désactivées par défaut, réglées cours par cours par l'enseignant :

- **Podium de l'engagement** : chaque semaine (lundi) ou chaque mois (le 1er), le top 1, 3 ou 5 des étudiants les plus actifs
  de la période passée reçoit une médaille d'or, d'argent ou de bronze (ex æquo = même médaille).
- **Paliers d'achèvement** : 25, 50, 75, 100 % des activités ; récompense donnée dès que le palier est atteint
  (observateur d'événement), une seule notification si plusieurs paliers sont atteints d'un coup.
- **Achèvement du cours**.
- **Bilan hebdomadaire** : chaque lundi, notification à chaque étudiant (activité de la semaine, achèvement, rang).

Chaque étudiant récompensé est **notifié** (fenêtre Moodle + e-mail selon ses préférences ; le bilan hebdomadaire est en
fenêtre Moodle par défaut, e-mail au choix de l'étudiant). Une même récompense n'est jamais donnée deux fois (colonne `rulekey`).
Tâche planifiée `\report_coursedash\task\auto_rewards` (chaque nuit à 1 h 20) ; bouton « Attribuer maintenant » sur la page des règles.

Après installation : mise à jour de la base (version 2026110401). Les liens étudiants sont ajoutés par le hook de navigation secondaire (db/hooks.php), car Moodle n’appelle pas la navigation des rapports pour les étudiants.

## Salutation dans le bandeau (0.13.2)

Le bandeau affiche « Bonjour Prénom, nous sommes le 4/11/2026 » avec le prénom de la personne connectée
(chaque enseignant voit son propre prénom, quel que soit le nombre d'enseignants du cours). La période reste
visible dans le filtre. Après installation : mise à jour de la base puis purge des caches.

## Groupe par défaut (0.13.3)

Un enseignant membre d'un groupe du cours arrive directement sur son groupe (première visite seulement, tant qu'aucun
groupe n'a été choisi dans la session). Le menu des groupes permet ensuite de passer à un autre groupe ou à « Tous les
participants ». Sans groupe, ou si le mode de groupe du cours est « Aucun groupe », c'est toute la classe.

## Barre des sections (0.13.4)

La barre de navigation des sections passe à la ligne au lieu de défiler horizontalement (plus de barre de défilement). Après installation : mise à jour de la base puis purge des caches.

## Messages groupés depuis le détail par étudiant (0.14.0)

- Tableau « Détail par étudiant » paginé (10, 25, 50 ou 100 par page, 25 par défaut) avec Précédent / Suivant ; la recherche,
  les filtres et le tri portent sur tous les étudiants.
- Cases à cocher par étudiant et pour toute la page ; la sélection est conservée d'une page à l'autre.
- Panneau « Actions sur la sélection » sous le tableau : objet, message, variables {prenom}, {nom}, {courriel},
  case « Appliquer à tous les résultats du filtre ». Envoi dans la messagerie Moodle de chaque étudiant (il peut répondre),
  puis retour automatique sur le tableau avec le nombre de messages envoyés.
- Les icônes enveloppe (tableau et « Étudiants à suivre ») préparent le message sur la même page.
- Pas de changement de base de données ; après installation : mise à jour puis purge des caches.

## Suivi des messages envoyés (0.15.0)

- Nouvelle colonne « Messages » dans « Détail par étudiant » : nombre de messages envoyés depuis le tableau de pilotage,
  en vert si tous sont lus, en orange s'il y en a un pas encore lu, en rouge si un message n'a pas pu être distribué.
- Un clic ouvre la liste des messages de l'étudiant : date, objet, texte reçu (variables remplacées), expéditeur et état
  (Lu, Pas encore lu, Non distribué). L'état « lu » est celui de la messagerie Moodle.
- Nouvelle table `report_coursedash_msg` (déclarée aux outils de confidentialité de Moodle, effacée avec le cours).
- Après installation : mise à jour de la base (version 2026111400) puis purge des caches.

## Sécurité

Voir `SECURITE.md`. Version 0.15.1 : nouvelle capacité `report/coursedash:message` (reprend les permissions de `:view` à la mise à jour), groupes séparés appliqués aux récompenses et aux images, courriel selon « Identité des utilisateurs », neutralisation des formules dans les exports, journalisation des messages et récompenses, vérification d’\inscription sur la page étudiant vue par l’nseignant.
