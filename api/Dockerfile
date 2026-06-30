FROM php:8.2-cli-alpine
RUN apk add --no-cache libpq-dev && docker-php-ext-install pdo_pgsql
WORKDIR /app
EXPOSE 8000
CMD ["php", "-S", "0.0.0.0:8000", "-t", "/app/api"]
