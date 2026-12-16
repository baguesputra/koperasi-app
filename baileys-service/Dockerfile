FROM node:22-alpine AS deps

WORKDIR /app

RUN apk add --no-cache git \
    && git config --global url."https://github.com/".insteadOf ssh://git@github.com/ \
    && git config --global url."https://github.com/".insteadOf git://github.com/

COPY package.json package-lock.json ./
RUN npm ci --omit=dev --legacy-peer-deps --ignore-scripts

FROM node:22-alpine

WORKDIR /app

COPY --from=deps /app/node_modules ./node_modules
COPY package.json index.js ./

RUN mkdir -p /app/session && chown -R node:node /app

USER node

EXPOSE 3000

CMD ["node", "index.js"]
