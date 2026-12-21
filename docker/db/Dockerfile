# PostgreSQL with PostGIS (places, route shapes) and pgvector (search by meaning): the image the
# tests run on, and the image the platform's shared server moves to (the brain needs both
# extensions; the other services do not notice them).
FROM postgis/postgis:18-3.6
RUN apt-get update \
 && apt-get install -y --no-install-recommends postgresql-18-pgvector \
 && rm -rf /var/lib/apt/lists/*
