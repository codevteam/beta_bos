FROM node:22-alpine AS build

WORKDIR /workspace
COPY package.json package-lock.json ./
COPY apps ./apps

RUN npm ci
ARG APP_WORKSPACE
ARG VITE_APP_HOST
ARG VITE_API_BASE_URL=/api/v1
ARG VITE_AUTH_BASE_URL=
ENV VITE_APP_HOST=${VITE_APP_HOST} \
    VITE_API_BASE_URL=${VITE_API_BASE_URL} \
    VITE_AUTH_BASE_URL=${VITE_AUTH_BASE_URL}
RUN npm run build --workspace ${APP_WORKSPACE}

FROM nginx:1.27-alpine
COPY docker/dev/nginx-spa.conf /etc/nginx/conf.d/default.conf
ARG APP_DIR
COPY --from=build /workspace/${APP_DIR}/dist /usr/share/nginx/html
