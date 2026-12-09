CREATE EXTENSION IF NOT EXISTS postgis;

-- Keep automated tests isolated from the developer database.
CREATE DATABASE vanora_test;
