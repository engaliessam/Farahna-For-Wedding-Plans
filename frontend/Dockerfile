# syntax=docker/dockerfile:1.7

FROM node:22-alpine AS build
WORKDIR /app
RUN chown node:node /app

USER node

ENV CI=true \
    NPM_CONFIG_AUDIT=false \
    NPM_CONFIG_CACHE=/home/node/.npm \
    NPM_CONFIG_FUND=false \
    NPM_CONFIG_UPDATE_NOTIFIER=false

COPY --chown=node:node package.json package-lock.json ./
RUN --mount=type=cache,target=/home/node/.npm,uid=1000,gid=1000 npm ci

# Copy only inputs required by Vite. In particular, local .env files and their
# secrets can never become part of this production build context layer.
COPY --chown=node:node index.html postcss.config.js tailwind.config.js vite.config.js ./
COPY --chown=node:node public ./public
COPY --chown=node:node src ./src

# Demo data is never compiled into the production image. The browser calls the
# same origin and Nginx forwards /api to Laravel, so no environment-specific API
# hostname is baked into the JavaScript bundle.
ENV NODE_ENV=production \
    VITE_ENABLE_DEMO_DATA=false
RUN npm run build

FROM nginx:stable-alpine AS runtime

COPY docker/nginx-main.conf /etc/nginx/nginx.conf
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build --chown=nginx:nginx /app/dist /usr/share/nginx/html

# Port 8080 and /tmp-based runtime files let Nginx run without root privileges.
USER nginx

EXPOSE 8080
STOPSIGNAL SIGQUIT

HEALTHCHECK --interval=15s --timeout=3s --start-period=5s --retries=5 \
    CMD wget -qO- http://127.0.0.1:8080/health > /dev/null || exit 1
