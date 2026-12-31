-- A small subset of the Supabase-only schema for exercising actual Laravel routes.
CREATE TABLE club(id_club int PRIMARY KEY, nom text, categorie text, id_utilisateur uuid);
CREATE TABLE etudiant(id_utilisateur uuid PRIMARY KEY, niveau text, apogee text);
CREATE TABLE marrain_parrain(id_utilisateur uuid, departement text);
CREATE TABLE bureau(id_bureau int PRIMARY KEY, id_club int, statut_mandat text, date_debut_mandat date, date_fin_mandat date);
CREATE TABLE appartenir(id_bureau int, id_utilisateur uuid, fonction text);
CREATE TABLE adherer(id_club int, id_utilisateur uuid, date_adhesion date);
CREATE TABLE proposer(id_club int, id_activite int);
CREATE TABLE document(id_activite int, date_creation timestamp);
CREATE TABLE decider(id_activite int, id_utilisateur uuid, date_decision timestamp,
                     id_decision int, statut_validation text, commentaire text);
CREATE TABLE activite(id_activite int PRIMARY KEY, nom text, description text, id_ade int, statut text, date_activite date,
                      lieu text, heure_debut time, heure_fin time, budget numeric, cout_reel numeric);
CREATE TABLE espace(num_espace text PRIMARY KEY, type_espace text, capacite int, disponibilite boolean);
CREATE TABLE reservation(id_reservation int PRIMARY KEY, id_activite int, date_reservation date,
                         statut_reservation text, heure_debut time, heure_fin time);
CREATE TABLE porter_sur(id_reservation int, num_espace text);
CREATE TABLE effectuer(id_reservation int, id_club int);
INSERT INTO espace VALUES ('A1', 'Amphi', 120, true);
INSERT INTO club VALUES (1, 'Robotique', 'Science', NULL);
INSERT INTO users(id_utilisateur, nom, prenom, email, role, email_verified_at, password, remember_token)
VALUES (gen_random_uuid(), 'Test', 'Sam', 'test@example.org', 'administration', now(), :'hash', 'excluded');

CREATE TABLE ade(id_ade int PRIMARY KEY, annee_universitaire text);
CREATE TABLE composer(id_ade int, id_utilisateur uuid, poste text);
CREATE TABLE participer(id_utilisateur uuid, id_activite int);
INSERT INTO users(id_utilisateur, nom, prenom, email, role, email_verified_at, password)
VALUES ('11111111-1111-4111-8111-111111111111', 'Test', 'Kim', 'student@example.org', 'etudiant', now(), :'hash');
INSERT INTO etudiant VALUES ('11111111-1111-4111-8111-111111111111','2','12345');
INSERT INTO adherer VALUES (1,'11111111-1111-4111-8111-111111111111',current_date);
CREATE TABLE exam_archive_probe (id serial PRIMARY KEY, payload bytea, label text UNIQUE);
INSERT INTO exam_archive_probe(payload, label) VALUES (decode('00ff00', 'hex'), 'Révision · مراجعة');

INSERT INTO chat_conversations(kind, pair_key, user_one_id, last_message_id, last_message_at)
VALUES ('administration', 'test', '11111111-1111-4111-8111-111111111111', 1, now());
INSERT INTO chat_messages(conversation_id, sender_id, sender_as_admin, body)
VALUES (1,'11111111-1111-4111-8111-111111111111',false,'Question');
