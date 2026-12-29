################################################################################
# Notification microservice – Python 3.12 / FastAPI / uvicorn
################################################################################
FROM python:3.12-slim
WORKDIR /app
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY . .
EXPOSE 8084
ENV PORT=8084
CMD ["python", "main.py"]
