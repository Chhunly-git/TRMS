# syntax=docker/dockerfile:1
# Build context is the repository root (see compose.yaml / compose.prod.yaml).
# Targets:
#   development - Vite dev server, source bind-mounted
#   production  - static build served by nginx

# ---------- development ----------
FROM node:24.12.0-alpine AS development

WORKDIR /app

COPY docker/vuejs/entrypoint.development.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/entrypoint.development.sh

EXPOSE 5173
CMD ["sh", "/usr/local/bin/entrypoint.development.sh"]

# ---------- build (production assets) ----------
FROM node:24.12.0-alpine AS build

WORKDIR /app

COPY vuejs-app/package.json vuejs-app/package-lock.json ./
RUN npm ci --ignore-scripts

COPY vuejs-app/ ./

# Vite inlines VITE_* variables at build time, so they are build args,
# not runtime env. Set them in compose.prod.yaml (or via --build-arg).
ARG VITE_APP_URL
ARG VITE_APP_API_URL
ARG VITE_APP_VERIFY_EMAIL_URL
ARG VITE_APP_RESET_PASSWORD_URL
ARG VITE_APP_GOOGLE_OAUTH_CALLBACK_URL
ENV VITE_APP_URL=$VITE_APP_URL \
    VITE_APP_API_URL=$VITE_APP_API_URL \
    VITE_APP_VERIFY_EMAIL_URL=$VITE_APP_VERIFY_EMAIL_URL \
    VITE_APP_RESET_PASSWORD_URL=$VITE_APP_RESET_PASSWORD_URL \
    VITE_APP_GOOGLE_OAUTH_CALLBACK_URL=$VITE_APP_GOOGLE_OAUTH_CALLBACK_URL

RUN npm run build

# ---------- production ----------
FROM nginx:1.29-alpine AS production

COPY docker/vuejs/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist /usr/share/nginx/html

EXPOSE 80
