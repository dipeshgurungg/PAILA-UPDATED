-- Adds ONE admin account. Safe to run more than once: it inserts nothing if the email already exists.
-- Does not touch any other row or table. Login: admin123@gmail.com (change it after first login).
USE paila_db;
INSERT INTO users (full_name, email, password_hash, role, status)
SELECT 'PAILA Admin', 'admin123@gmail.com', '$2y$12$BQyw6GTgtQyYY/MOZYF9tu010NAagAfevA7JYaNWCy.CBrapqs31O', 'admin', 'active'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'admin123@gmail.com');
