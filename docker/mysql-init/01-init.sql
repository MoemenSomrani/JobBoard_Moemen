-- Creates both databases needed by the project.
-- jobboard_amine  -> Symfony monolith
-- jobdb           -> Job microservice (Spring Boot auto-creates tables via JPA, we just need the schema)
CREATE DATABASE IF NOT EXISTS `jobboard_amine` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `jobdb`          CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
