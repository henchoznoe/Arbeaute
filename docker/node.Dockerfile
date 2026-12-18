FROM node:26.15.1-bookworm-slim
RUN npm install --global pnpm@12.30.1
WORKDIR /app
COPY package.json pnpm-lock.yaml pnpm-workspace.yaml .npmrc ./
RUN pnpm install --frozen-lockfile
COPY . .
CMD ["pnpm", "dev"]
