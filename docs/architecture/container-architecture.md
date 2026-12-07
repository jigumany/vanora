# Container architecture

Compose runs `api` (PHP-FPM), `nginx`, `web` (Next development server), `postgres` (PostGIS), `redis`, `horizon`, `scheduler` and `mailpit`. API, Horizon and scheduler build the same PHP image. Only web, Nginx/API and Mailpit UI have host ports. PostgreSQL and Redis remain on the private Compose network. PostgreSQL and Redis data use named volumes.
