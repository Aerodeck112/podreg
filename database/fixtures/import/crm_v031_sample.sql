-- PODREG CRM v0.3.1 — FIXTURE ANONIM pentru testele de import (date fictive; compatibil cu schema-v031.sql).
-- Format apropiat de mysqldump / phpMyAdmin. NU conține date reale, parole reale sau tokenuri reale.
/*!40101 SET NAMES utf8mb4 */;
SET FOREIGN_KEY_CHECKS=0;

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('super_admin','admin','sales','viewer') NOT NULL DEFAULT 'sales',
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

LOCK TABLES `users` WRITE;
INSERT INTO `users` VALUES (1,'Admin Tehnic','tehnic@example.test','$2y$10$FIXTUREHASHNOTREALxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx','super_admin',1,'2026-01-10 09:00:00',NULL),(2,'Patron Fictiv','patron@example.test','$2y$10$FIXTUREHASHNOTREALyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyy','admin',1,'2026-01-10 09:05:00','2026-03-01 12:00:00'),(3,'Vânzări Unu','vanzari1@example.test','$2y$10$FIXTUREHASHNOTREALzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzz','sales',1,'2026-01-11 10:00:00',NULL),(4,'Cititor Doar','cititor@example.test','$2y$10$FIXTUREHASHNOTREALwwwwwwwwwwwwwwwwwwwwwwwwwwwwwwwwwwwww','viewer',0,'2026-02-01 08:30:00',NULL);
UNLOCK TABLES;

INSERT INTO `leads` (`id`, `reference`, `source`, `name`, `phone`, `email`, `location`, `sqm`, `project_stage`, `message`, `status`, `estimate_total`, `estimate_currency`, `utm_source`, `utm_medium`, `utm_campaign`, `assigned_to`, `created_at`, `updated_at`) VALUES
(1, 'POD-2026-00001', 'configurator', 'Client Unu', '0700 000 001', 'client1@example.test', 'Cluj-Napoca', 60.00, 'Am teren', 'Doresc o cabană de 60 m², cu terasă.\nRevin cu detalii.', 'offer_sent', 22500.00, 'EUR', 'google', 'cpc', 'cabane-iarna', 3, '2026-01-15 10:30:00', '2026-02-02 16:45:00'),
(2, 'POD-2026-00002', 'contact', 'Client Doi', '0700000002', NULL, 'Brașov', NULL, NULL, 'Întrebare despre foișor', 'new', NULL, 'EUR', NULL, NULL, NULL, NULL, '2026-01-20 08:00:00', NULL),
(3, 'POD-2026-00003', 'configurator', 'Client Trei', '+40 700 000 003', 'client3@example.test', 'Târgu Mureș', 114.00, 'Am proiect', 'Model Poiana Mărului; l\'aș vrea cu terasă.', 'offer_draft', 42750.00, 'EUR', 'facebook', 'social', NULL, 3, '2026-02-03 14:20:00', '2026-02-04 09:00:00'),
(4, 'POD-2026-00004', 'manual', 'Client Patru', '0700 000 004', 'client4@example.test', 'Sibiu', 35.50, 'Caut teren', NULL, 'contacted', 13312.50, 'EUR', NULL, NULL, NULL, 2, '2026-02-10 11:00:00', '2026-02-11 11:00:00'),
(5, 'POD-2026-00005', 'manual', 'Client Cinci SRL', '0700 000 005', 'achizitii@firma-fictiva.example.test', 'Reghin', NULL, NULL, 'Foișor pentru pensiune; ofertă în lei.', 'negotiation', 37345.00, 'RON', NULL, NULL, NULL, 2, '2026-02-15 09:15:00', '2026-03-01 10:00:00'),
(6, 'POD-2026-00006', 'configurator', 'Client Unu', '0700 000 001', 'CLIENT1@example.test', 'Cluj-Napoca', 22.00, 'Am teren', 'Al doilea proiect: tiny house pentru grădină.', 'qualified', 8250.00, 'EUR', 'google', 'organic', NULL, 3, '2026-03-02 18:05:00', NULL),
(7, 'POD-2026-00007', 'contact', 'Client Șapte', '0700 000 007', 'client7@example.test', NULL, 80.00, NULL, 'Mesaj cu "ghilimele" și ; punct și virgulă (test parser).', 'won', 30000.00, 'EUR', NULL, NULL, NULL, 2, '2026-03-10 12:00:00', '2026-04-01 12:00:00'),
(8, 'POD-2026-00008', 'contact', 'Client Opt', '0700 000 008', 'client8@example.test', 'Bistrița', NULL, NULL, NULL, 'lost', NULL, 'EUR', NULL, NULL, NULL, NULL, '2026-03-28 23:30:00', '2026-03-29 03:30:00'),
(9, 'POD-2026-00009', 'configurator', 'Client Nouă', '0700 000 009', 'client9@example.test', 'Oradea', 300.00, 'Am proiect', NULL, 'to_contact', 112500.00, 'EUR', NULL, NULL, NULL, NULL, '2026-06-30 23:59:59', NULL),
(10, 'POD-2026-00010', 'legacy', 'Client Zece', '0700 000 010', NULL, NULL, 10.00, NULL, NULL, 'archived', 3750.00, 'EUR', NULL, NULL, NULL, 4, '2026-07-01 00:10:00', NULL);

INSERT INTO `notes` (`id`,`lead_id`,`user_id`,`note`,`created_at`) VALUES (1,1,3,'Sunat clientul; dorește ofertă detaliată.','2026-01-16 09:00:00'),(2,1,2,'Discuție despre termen de livrare.','2026-01-25 15:30:00'),(3,3,3,'A trimis schița.','2026-02-04 08:45:00'),(4,7,NULL,'Notă fără autor.','2026-03-11 10:00:00'),(5,999,3,'Notă orfană (lead șters).','2026-03-12 10:00:00');

INSERT INTO `tasks` (`id`,`lead_id`,`user_id`,`title`,`due_at`,`status`,`created_at`) VALUES (1,1,3,'Follow-up ofertă','2026-02-10 10:00:00','open','2026-02-02 17:00:00'),(2,3,3,'Finalizează devizul','2026-02-06 12:00:00','done','2026-02-04 09:05:00'),(3,NULL,2,'Verifică stocul de lemn','0000-00-00 00:00:00','open','2026-02-20 08:00:00'),(4,5,2,'Sună pentru avans',NULL,'open','2026-03-01 10:05:00');

INSERT INTO `offers` (`id`,`lead_id`,`version_no`,`status`,`title`,`subtotal`,`vat_percent`,`vat_value`,`total`,`currency`,`notes`,`valid_until`,`created_by`,`created_at`,`updated_at`) VALUES
(1,1,1,'sent','Cabană 60 m² — kit automontaj',22500.00,21.00,4725.00,27225.00,'EUR','Transport neinclus.','2026-03-01',3,'2026-01-28 10:00:00','2026-01-29 09:00:00'),
(2,1,2,'accepted','Cabană 60 m² — kit automontaj (revizuit)',23100.50,21.00,4851.11,27951.61,'EUR','Include terasă opțională.','2026-03-15',3,'2026-02-02 16:00:00','2026-02-02 16:45:00'),
(3,3,1,'draft','Poiana Mărului — ofertă tehnică',56960.00,0.00,0.00,56960.00,'EUR',NULL,NULL,3,'2026-02-04 09:00:00',NULL),
(4,5,1,'sent','Foișor 4x4 m',31382.35,19.00,5962.65,37345.00,'RON',NULL,'2026-03-31',2,'2026-02-20 13:00:00','2026-02-21 08:00:00'),
(5,999,1,'draft','Ofertă orfană',100.00,0.00,0.00,100.00,'EUR',NULL,NULL,NULL,'2026-02-22 13:00:00',NULL);

INSERT INTO `offer_items` (`id`,`offer_id`,`position_no`,`description`,`qty`,`unit`,`unit_price`,`line_total`) VALUES
(1,1,1,'Structură pereți lemn masiv 100×200 mm',60.00,'m2',300.00,18000.00),
(2,1,2,'Șarpantă și astereală',1.00,'buc',4500.00,4500.00),
(3,2,1,'Structură pereți lemn masiv 100×200 mm',60.00,'m2',300.00,18000.00),
(4,2,2,'Șarpantă și astereală',1.00,'buc',4500.00,4500.00),
(5,2,3,'Terasă acoperită 30 m²',1.00,'buc',600.50,600.50),
(6,3,1,'Kit complet Poiana Mărului',1.00,'buc',56960.00,56960.00),
(7,4,1,'Foișor 4x4 m, lemn de molid',1.00,'buc',31382.35,31382.35),
(8,998,1,'Poziție orfană',1.00,'buc',1.00,1.00);

INSERT INTO `offer_item_meta` (`id`,`offer_item_id`,`item_code`,`category`,`is_optional`) VALUES (1,1,'A.1','Structură',0),(2,2,'A.2','Acoperiș',0),(3,3,'A.1','Structură',0),(4,4,'A.2','Acoperiș',0),(5,5,'B.1','Opționale',1),(6,7,NULL,'',0),(7,997,'Z.9','Orfan',0);

INSERT INTO `offer_meta` (`id`,`offer_id`,`meta_key`,`meta_value`) VALUES
(1,1,'offer_no','OF-2026-001'),(2,1,'cabin_title','Cabană 60 m²'),(3,1,'public_token','fixturetoken000000000000000000000000000000000001'),(4,1,'sent_at','2026-01-29 09:00:00'),(5,1,'surface_sqm','60'),
(6,2,'offer_no','OF-2026-001'),(7,2,'public_token','fixturetoken000000000000000000000000000000000002'),(8,2,'sent_at','2026-02-02 16:45:00'),(9,2,'signatory','Patron Fictiv'),
(10,3,'intro_text','Vă mulțumim pentru interes.'),
(11,4,'offer_no','OF-2026-002'),(12,4,'public_token','fixturetoken000000000000000000000000000000000004'),(13,4,'sent_at','2026-02-21 08:00:00'),
(14,996,'offer_no','ORFAN');

INSERT INTO `offer_sections` (`id`,`offer_id`,`position_no`,`title`,`body`) VALUES (1,1,1,'Condiții de livrare','EXW Răstolița.\nTermen: 60 de zile.'),(2,2,1,'Condiții de livrare','EXW Răstolița.\nTermen: 75 de zile.'),(3,2,2,'Garanție','Conform contractului.');

INSERT INTO `activities` (`id`,`lead_id`,`user_id`,`type`,`description`,`created_at`) VALUES (1,1,NULL,'lead_created','Lead creat din configurator','2026-01-15 10:30:00'),(2,1,3,'status_changed','Status: new → contacted','2026-01-16 09:01:00'),(3,1,3,'offer_sent','Oferta V1 trimisă','2026-01-29 09:00:00'),(4,NULL,1,'system','Actualizare aplicație','2026-02-01 07:00:00'),(5,3,3,'note_added','Notă adăugată','2026-02-04 08:45:00');

INSERT INTO `settings` (`id`,`setting_key`,`setting_value`) VALUES (1,'company_name','PODREG (fixture)'),(2,'company_phone','+40 700 000 000'),(3,'api_token','FIXTURE-API-TOKEN-NOT-REAL'),(4,'estimate_price_sqm','375'),(5,'mail_from','no-reply@example.test'),(6,'smtp_password','fixture-smtp-pass'),(7,'app_version','0.3.1'),(8,'offer_validity_days','30');

INSERT INTO `update_history` (`id`,`from_version`,`to_version`,`package_name`,`backup_path`,`status`,`details`,`user_id`,`created_at`) VALUES (1,'0.2.9','0.3.0','podreg-crm-update-030.zip','/home/fixture/backups/b1.zip','success','OK',1,'2026-01-12 07:00:00'),(2,'0.3.0','0.3.1','podreg-crm-update-031.zip',NULL,'success',NULL,1,'2026-02-01 07:00:00');

INSERT INTO `lead_documents` (`id`,`lead_id`,`user_id`,`original_name`,`stored_name`,`mime_type`,`file_size`,`created_at`) VALUES (1,1,3,'schita-teren.pdf','doc_fixture_0001.pdf','application/pdf',45,'2026-01-17 12:00:00'),(2,3,3,'plan client.txt','doc_fixture_0002.txt','text/plain',27,'2026-02-04 08:50:00'),(3,7,2,'contract-semnat.pdf','doc_fixture_0003_missing.pdf','application/pdf',1000,'2026-04-01 12:00:00');

SET FOREIGN_KEY_CHECKS=1;
