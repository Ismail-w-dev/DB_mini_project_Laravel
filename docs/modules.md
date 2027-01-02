# Les modules ajoutés

## Langues

Le site est en français par défaut, et les pages publiques restent en français. Dans **Mon espace → Langue**, l’utilisateur choisit Français, English ou العربية. Toute l’interface change, avec l’affichage de droite à gauche pour l’arabe. Le choix est gardé dans `users.locale`, donc il suit le compte sur un autre appareil. Les comptes de démonstration gardent le choix dans le navigateur, jusqu’à la déconnexion, car leur mot de passe est public.

Les noms de clubs, les titres d’activités et les descriptions sont des données saisies : ils restent dans leur langue d’origine.

## Salles (`espace`, `reservation`, `porter_sur`, `effectuer`)

| Requête | Rôle |
|---|---|
| GET /api/espaces?date= | Espaces, disponibilité et créneaux du jour |
| GET /api/reservations | Demandes visibles par le compte connecté |
| POST /api/reservations | Demander une ou plusieurs salles pour une activité |
| POST /api/reservations/{id}/decision | Accepter ou refuser (administration, responsable) |
| POST /api/reservations/{id}/annulation | Annuler (personnel avec motif, ou présidence de l’organisateur) |

Deux créneaux se chevauchent si le début de l’un est avant la fin de l’autre et inversement. Deux demandes en attente peuvent viser le même créneau. Dès que l’une est acceptée, l’autre ne peut plus l’être (erreur 409). Les lignes de `espace` sont verrouillées avec `lockForUpdate()` pendant le contrôle, donc deux acceptations simultanées ne passent pas toutes les deux.

Une demande est refusée si `espace.disponibilite` est faux ou si la restriction `book_room` touche l’étudiant ou son club. Refuser ou annuler une activité libère ses salles. Changer sa date ou son horaire annule la demande de salle, qu’il faut refaire.

## Circuit de validation d’une activité (`activity_requests`, `decider`)

Le président remplit le formulaire et joint la demande complète en PDF (3 Mo maximum, signature `%PDF-` vérifiée ; 3 envois par minute, 15 par heure et 40 par jour). La demande passe ensuite par ces étapes :

1. **Marraine / parrain** du club.
2. **ADE** de l’année : président ou vice-président. Personne ne valide pour l’ADE la demande d’un club qu’il préside.
3. **Vie estudiantine** : responsable, ou directrice adjointe chargée de la vie étudiante.
4. **Secrétariat général**, seulement si la vie estudiantine juge qu’un budget ou de la logistique est nécessaire et lui transmet la demande. Sinon, elle valide directement.

L’activité reste `en_attente` jusqu’à la dernière décision. `activity_requests.etape` indique qui doit décider, et chaque décision est gardée dans `decider` (`transmise` quand une autre étape suit). Chaque étape peut refuser avec un motif. La nouvelle soumission repart alors du début. La demande n’est modifiable qu’avant le premier accord.

Une activité de l’ADE commence à l’étape 3. Les demandes déposées avant ce circuit n’ont pas de PDF : la vie estudiantine les décide seule. Un club sans marraine ni parrain ne peut pas soumettre de demande, et sans ADE pour l’année en cours les demandes restent à l’étape 2.

**Suivi.** Chaque carte de la page **Activités** montre les étapes du circuit et l’historique des décisions. Un président sortant garde ses droits jusqu’à la validation du nouveau bureau. Si l’administration lui retire ce rôle, il voit encore ses demandes en lecture seule. Un membre d’un bureau voit aussi les activités publiques de l’ADE et de ses autres clubs, sans leur budget.

## Suite du cycle d’une activité

`en_attente` → `validee` → `realisee` → `archivee`, avec `refusee` et `annulee` à côté.

| Action | Qui | Condition |
|---|---|---|
| Soumettre à nouveau | Présidence de l’organisateur | Activité refusée (2 fois max, avec au moins une modification ; 3e refus définitif) |
| Déclarer réalisée, avec `cout_reel` | Personnel ou présidence | Activité validée, date atteinte |
| Archiver | Personnel | Activité réalisée |
| Annuler, avec motif | Personnel ou présidence | Activité en attente ou validée |

Un même club (ou l’ADE) ne peut pas avoir plus de **3 activités en attente** à la fois pour de nouvelles propositions ; dès qu’une décision est prise, une place se libère. Une activité refusée peut toutefois être soumise à nouveau (jusqu’à 2 fois, en modifiant au moins un champ) même si le club a déjà 3 demandes en attente. Au 3e refus, elle est refusée définitivement. Enfin, un même organisateur ne peut pas créer ou renommer un doublon (même nom et même date qu’une activité en attente ou validée).

Une activité proposée par plusieurs clubs ne peut pas être modifiée par un seul président. Seul le personnel la gère.

**Participation.** Un étudiant s’inscrit à une activité validée jusqu’au jour même. À partir de ce jour, l’organisateur décoche les absents. La table `participer` n’a pas de colonne de présence : après le pointage, elle ne garde que les présents, et le retrait des absents est tracé dans le journal d’audit.

## Calendrier

GET /api/calendrier?debut=&fin= avec les filtres `club`, `ade`, `espace` et `statut`. Tout compte connecté voit les activités validées, réalisées et archivées. Une salle acceptée pour une activité encore en attente apparaît comme « Salle réservée », sans le nom de l’activité.

## ADE et trombinoscopes (`ade`, `composer`)

Chaque utilisateur ajoute sa photo dans **Mon espace → Photo de profil**. Le navigateur la recadre en carré de 400 pixels, puis elle est enregistrée dans la table `user_photos`. Sans photo, les initiales s’affichent. Les photos des bureaux et de l’ADE sont visibles par tous les comptes connectés. Celles des simples membres suivent les droits d’accès au club. Les comptes de démonstration ne peuvent pas envoyer de photo.

Le directeur et la direction adjointe de la vie étudiante peuvent corriger le prénom, le nom, le téléphone, la photo et, pour un étudiant, le niveau d’un autre compte dans **Administration → Comptes → Modifier le profil** (`PUT /api/admin/users/{id}/profile`). Seul le directeur peut modifier un compte de l’administration. Le changement de niveau suit les mêmes règles qu’avant (bureau en cours, présidence). Pour un étudiant, le nom et le niveau sont aussi corrigés dans la liste de la scolarité. Chaque modification est inscrite dans le journal d’audit.

L’administration et le responsable créent l’ADE de l’année en cours et sa composition. Président, vice-président, secrétaire général et trésorier ont un seul titulaire. Une ADE d’une année passée n’est plus modifiable. La présidence de l’ADE en cours propose des activités et demande des salles comme un président de club.

Les bureaux sont visibles par tous. Les simples membres d’un club ne sont visibles que par les personnes qui peuvent ouvrir ce club.

## Renouvellement des bureaux (`club_roles`, `club_suivis`)

Le directeur et la direction adjointe de la vie étudiante clôturent puis ouvrent les mandats depuis **Clubs → Renouveler les bureaux**, pour un, plusieurs ou tous les clubs.

- **Président sortant** : il garde tous ses droits, sans être affiché, jusqu’à la validation du nouveau bureau. Si son compte est archivé, le vice-président prend le relais.
- **Nouveau bureau** : la personne en charge reçoit un e-mail et un message, puis envoie le trombinoscope. L’administration l’accepte ou le refuse, sans le modifier.
- **Consultant** : rôle de l’ancien président après la validation, en lecture seule. L’administration peut le retirer.
- **Appel aux étudiants** : si le président et le vice-président sont partis, les étudiants éligibles reçoivent un message et peuvent se proposer. L’administration choisit.
- **Archivage** : un club sans membre, sans bureau, sans responsable et sans volontaire pendant 3 mois est archivé, et peut être restauré.

`club_roles` contient les rôles `consultant`, `volontaire`, `responsable` et `retire`. `club_suivis` contient l’échéance, le dernier rappel, l’appel et l’archivage.

## Documents (`document`, `pre_valider`)

L’affiche, la liste et le rapport sont des pages A4 à imprimer ou à enregistrer en PDF depuis le navigateur. Elles sont construites à partir des données du moment, donc aucun fichier n’est stocké sur le serveur. `document` garde la trace du document créé.

La restriction `generate_documents` bloque la création et l’ouverture des listes et des rapports. Un membre de l’ADE en cours donne un avis favorable ou défavorable sur les affiches des activités validées de son année. L’avis est consultatif. Il est écrit au début de `pre_valider.commentaire`, comme dans les données de démonstration.

Si une clé étrangère de `reservation.id_utilisateur` ou `document.id_utilisateur` ne vise que la table `administration`, une action faite par un autre rôle laisse cette colonne vide. L’auteur reste dans le journal d’audit pour les réservations.

## Tests

`php vendor/bin/phpunit --filter "VieDesActivitesTest|LangueTest|ChatTest|CompteRenduTest"` crée les tables en mémoire avec SQLite. La base partagée n’est pas touchée.

## Discussions internes (`chat_conversations`, `chat_messages`)

Page `/chat` accessible à tous les comptes confirmés :

- Tout utilisateur vérifié et non suspendu peut contacter les autres membres autorisés.
- **Anonymat de l’Administration :** les comptes individuels de l’administration n’apparaissent jamais par leur nom ; un seul contact institutionnel **« Administration »** est proposé, et les réponses envoyées par l’administration s’affichent toujours sous le nom « Administration ».
- **Présidents de club ↔ Marraines / Parrains :** un président de club ne peut contacter que la marraine ou le parrain de son propre club (les autres étudiants ne peuvent contacter aucun parrain), et symétriquement une marraine ou un parrain ne peut contacter côté étudiants que les présidents actifs des clubs qu’il parraine.

## Compte rendu (PDF) et liste des présents (Excel) (`activity_reports`)

Une fois l’activité terminée (`realisee`, ou `validee` après sa date/heure de fin), une interface dédiée dans le workflow des activités (**Envoyer le compte rendu**) permet au président du club organisateur de téléverser deux fichiers obligatoires lors du premier envoi :

- **Compte rendu (`compte_rendu_pdf`) :** format `.pdf` uniquement, **2 Mo maximum**, signature `%PDF-` vérifiée.
- **Liste des présents (`presence_excel`) :** format `.xlsx`, `.xls` ou `.csv`, **1 Mo maximum**, contenu vérifié (archive ZIP contenant `[Content_Types].xml` et `xl/` pour `.xlsx`, signature OLE2 pour `.xls`, UTF-8 sans octet nul pour `.csv`).
- **Limitation de débit (`compte-rendu-upload`) :** 2 envois par minute et 10 par heure par utilisateur (charge combinée plafonnée à 3 Mo, sous la limite de 4,5 Mo de Vercel).

Les fichiers sont encodés en base64 dans PostgreSQL (`activity_reports`), jamais sélectionnés dans les listes, et téléchargeables uniquement via `GET /api/activites/{id}/compte-rendu/fichiers/{pdf|excel}` par les personnes autorisées. L’envoi trace l’action dans le journal d’audit et notifie l’Administration (messagerie officielle et onglet **Comptes rendus** du centre d’administration).
