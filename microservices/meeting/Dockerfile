################################################################################
# Meeting microservice – Node.js 20 / Express
################################################################################
FROM node:20-alpine
WORKDIR /app
COPY package*.json ./
RUN npm ci --omit=dev
COPY . .
EXPOSE 8083
ENV PORT=8083
CMD ["node", "index.js"]
