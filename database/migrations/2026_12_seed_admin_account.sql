-- PAILA: add the admin login account (admin123@gmail.com).
-- Safe to run more than once: inserts only if the email is not already used.
-- Does not touch any existing user (e.g. ecommercepaila@gmail.com stays a customer).
-- Run against paila_db (phpMyAdmin > paila_db > SQL tab, or: mysql -u root paila_db < this file).
-- Change the password after first login.
INSERT INTO users (full_name, email, password_hash, role, status)
SELECT 'PAILA Admin', 'admin123@gmail.com', '$2y$12$Ks.vG25uDMkGAUF.KYI/se2lH7wOdwVcT3YVDLtHetex8yTMy4B.e', 'admin', 'active'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'admin123@gmail.com');
