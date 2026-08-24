FROM node:22-alpine

WORKDIR /workspace

COPY package.json package-lock.json ./
COPY apps ./apps

RUN npm ci

ARG APP_DIR
WORKDIR /workspace/${APP_DIR}

EXPOSE 5173

CMD ["npm", "run", "dev", "--", "--host", "0.0.0.0"]
