# Parsanjeet Team EMS — Render deployment

## Required Render service
- Service type: Web Service
- Runtime: Docker
- Persistent disk mount path: /var/www/html/data
- Recommended health check path: leave blank

## Environment variables
Optional AI:
- OPENAI_API_KEY = your OpenAI API key

Strongly recommended outer access protection:
- SITE_USER = a shared gate username
- SITE_PASSWORD = a strong shared gate password

## Important
- Use a PRIVATE GitHub repository because the data folder contains application records.
- A persistent disk requires a paid Render web-service instance.
- Without a disk, changes stored by the app can disappear after a restart or redeploy.
- reset.php is blocked by the Docker Apache configuration for production safety.
