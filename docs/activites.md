# Présenter le circuit de validation d’une activité

## Exemple à expliquer en une minute

Le Club Informatique veut organiser un atelier Git vendredi prochain, de 9 h à 11 h, avec un budget de 200 DH. Sa présidente se connecte avec son compte étudiant. Laravel vérifie sa fonction dans `appartenir`, puis le club, le statut et les dates du mandat dans `bureau`. Il vérifie aussi les sanctions de la présidente et du club.

Quand elle envoie le formulaire, Laravel crée l’activité avec le statut `en_attente`. PostgreSQL attribue un identifiant. Laravel utilise cet identifiant pour relier l’activité au club dans `proposer`.

La marraine ou le parrain du club, puis l’ADE, puis la vie estudiantine retrouvent l’atelier dans **Activités** et décident à leur tour. Si un budget ou de la logistique est nécessaire, la vie estudiantine transmet la demande au secrétariat général, qui décide en dernier (voir [modules.md](modules.md)). Chacun peut valider ou refuser. Un refus doit être expliqué. Le système garde la date, l’auteur, le résultat et le commentaire dans `decider`, met à jour `activite.statut` et dépose un message dans la messagerie de la présidence du club. Le tableau de bord relit ces mêmes données à son prochain chargement.

## Où regarder dans le code

La page `frontend/src/pages/Activites.jsx` affiche les formulaires et appelle l’API. Les routes de `routes/api.php` dirigent les requêtes vers `app/Http/Controllers/ActiviteController.php`.

| Requête | Méthode | Rôle |
|---|---|---|
| GET /api/activites | index | Filtrer les activités selon le compte connecté |
| POST /api/activites | store | Créer l’activité et la rattacher au club |
| PUT /api/activites/{id} | update | Corriger une proposition en attente du club présidé |
| GET /api/activites/{id}/demande | demande | Télécharger la demande en PDF |
| POST /api/activites/{id}/decision | decider | Enregistrer la décision de l’étape en cours |
| POST /api/activites/{id}/resoumission | resoumettre | Corriger une proposition refusée et la soumettre à nouveau |

La réalisation, l’archivage, l’annulation et les inscriptions sont expliqués dans [modules.md](modules.md).

## Trois questions possibles du professeur

**Pourquoi deux tables pour la proposition ?** Une activité peut avoir plusieurs clubs organisateurs. La table d’association `proposer` évite de répéter la description, le budget et la date. Le formulaire crée une proposition pour un seul club. Les propositions communes existantes restent consultables et aucun président ne peut les modifier seul.

**Pourquoi une transaction ?** Si la création du lien avec le club échoue, la transaction annule aussi la création de l’activité. La décision et le changement de statut suivent le même principe. L’envoi du courriel intervient séparément après la réponse HTTP.

**Que se passe-t-il si deux responsables valident en même temps ?** PostgreSQL verrouille la ligne avec `lockForUpdate()`. La deuxième requête attend, relit le statut et reçoit une erreur 409 si la première décision a déjà été enregistrée.

## Démonstration sur une base de test

1. Créer l’atelier avec le compte président. Modifier le budget avant la décision.
2. Avec le compte de la marraine ou du parrain, tenter un refus sans motif. Saisir ensuite « Salle indisponible » et confirmer.
3. Revenir au compte président. Actualiser la liste, ouvrir **Refusée** et montrer le motif et la messagerie.
4. Valider une deuxième proposition à chaque étape et montrer qu’elle ne peut plus être modifiée.

Le lieu est indicatif et sert aux activités hors campus. Une salle se demande dans la page **Salles** (voir [modules.md](modules.md)).

Les tests de `tests/Feature/ActiviteTest.php` créent les tables nécessaires en mémoire avec SQLite. Depuis la copie de développement configurée pour les tests, lancer `php vendor/bin/phpunit --filter ActiviteTest`. Les notifications sont simulées.
