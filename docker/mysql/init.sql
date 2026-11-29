ALTER DATABASE classease CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Keep the application account least-privileged on fresh volumes.
REVOKE ALL PRIVILEGES ON `classease`.* FROM 'classease'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES,
      CREATE TEMPORARY TABLES, LOCK TABLES
ON `classease`.* TO 'classease'@'%';
