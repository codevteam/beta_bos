FROM php:8.4-cli-alpine

RUN docker-php-ext-install fileinfo

WORKDIR /app
COPY public ./public

EXPOSE 8080

CMD ["php", "-S", "0.0.0.0:8080", "-t", "public"]
