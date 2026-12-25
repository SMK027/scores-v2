-- Base dédiée aux tests automatisés (php artisan test), créée au premier démarrage de MariaDB.
CREATE DATABASE IF NOT EXISTS scores_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL ON scores_test.* TO 'scores_user'@'%';
FLUSH PRIVILEGES;
