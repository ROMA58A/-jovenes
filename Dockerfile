FROM php:8.2-apache
# Instalar extensiones de PDO para MySQL
RUN docker-php-ext-install pdo pdo_mysql
# Copiar tus archivos al servidor
COPY . /var/www/html/
# Exponer el puerto 80
EXPOSE 80