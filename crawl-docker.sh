#!/bin/bash
# Convenience script to run crawler in Docker

# Check if containers are running
if ! docker-compose ps | grep -q "Up"; then
    echo "Starting containers..."
    docker-compose up -d
    sleep 5
fi

# Pass all arguments to the crawl command
docker-compose exec app ./crawl "$@"