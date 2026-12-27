# report_coursedash — Note de sécurité (version 0.15.1)

Plugin de rapport Moodle 5.0+ « Mon tableau de pilotage pédagogique », UVT.

## Points d'entrée et contrôles

| Script | Accès | Contrôles |
|---|---|---|
| index.php | enseignant | require_login(course), report/coursedash:view, mode groupes séparés appliqué ; export en lecture seule |
| student.php | étudiant (soi) / enseignant | viewown ou view ; userid doit être inscrit au cours et visible dans les groupes de l'enseignant |
| ranking.php | étudiant / enseignant | viewranking ; activation par moodle/course:update + sesskey ; masquage de son nom + sesskey |
| reward.php | enseignant | report/coursedash:reward (RISK_SPAM), sesskey, étudiant inscrit et visible (groupes) |
| rewards.php | étudiant (ses récompenses) / enseignant | suppression : :reward + sesskey + étudiant visible (groupes) |
| autorewards.php | enseignant | :reward, formulaire moodleform (sesskey), « lancer maintenant » en POST + sesskey |
| message.php | enseignant | :view + report/coursedash:message (RISK_SPAM, RISK_PERSONAL) + moodle/site:sendmessage, POST + sesskey, destinataires limités aux étudiants visibles du cours (1000 max), respect des préférences de messagerie (can_send_message) |
| pluginfile | images de récompenses | destinataire, ou enseignant qui voit l'étudiant (groupes) |

## Données
- Lecture des tables Moodle via l'API $DB, requêtes paramétrées uniquement (get_in_or_equal, paramètres nommés).
- Tables propres : report_coursedash_reward, report_coursedash_msg. Préférence utilisateur report_coursedash_hiddenin.
- Privacy API : métadonnées, export et suppression pour les 2 tables et la préférence ; suppression à la suppression du cours.
- Courriel : affiché/exporté uniquement si « Identité des utilisateurs » le permet (moodle/site:viewuseridentity).
- Genre : estimé à partir des prénoms, affiché uniquement en totaux, jamais par étudiant.

## Sorties
- Mustache échappé ; {{{ }}} uniquement pour du HTML produit par le cœur (user_picture, menu de groupes).
- JavaScript : contenu utilisateur inséré avec textContent uniquement.
- Messages : texte nettoyé (PARAM_TEXT) puis échappé (s()).
- Export CSV/Excel : neutralisation des formules (= + - @ en tête de cellule).
- Téléversement : PNG/JPEG/GIF/WebP seulement (SVG refusé), 2 Mo max, contrôle MIME réel (finfo) + is_valid_image().

## Traçabilité (journaux Moodle)
- Tableau consulté, message envoyé (par destinataire), récompense donnée.

## Points laissés à la décision de l'établissement
- Classement : quand l'enseignant l'active, les 5 premiers sont nommés aux autres étudiants sauf si l'étudiant masque son nom (option « opt-out »).
- Historique des messages : conservé jusqu'à la suppression du cours ou une demande de suppression (Privacy API) ; pas de purge automatique.
