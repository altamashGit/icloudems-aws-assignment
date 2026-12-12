#!/bin/bash
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive

# Replace these two values before pasting into the Launch Template.
AWS_REGION="ap-south-1"
ACCOUNT_ID="079184685119"

ECR_URI="${ACCOUNT_ID}.dkr.ecr.${AWS_REGION}.amazonaws.com/icloudems-erp:latest"
DB_HOST="icloudems-erp-db.c7wksiusmpi6.ap-south-1.rds.amazonaws.com"
DB_PASSWORD_PARAMETER="/icloudems/prod/db_password"

apt-get update -y
apt-get install -y docker.io awscli curl
systemctl enable --now docker

aws ecr get-login-password --region "$AWS_REGION" \
  | docker login --username AWS --password-stdin \
      "${ACCOUNT_ID}.dkr.ecr.${AWS_REGION}.amazonaws.com"

docker pull "$ECR_URI"

DB_PASS="$(aws ssm get-parameter \
  --name "$DB_PASSWORD_PARAMETER" \
  --with-decryption \
  --query 'Parameter.Value' \
  --output text \
  --region "$AWS_REGION")"

docker rm -f icloudems-erp >/dev/null 2>&1 || true
docker run -d \
  --name icloudems-erp \
  --restart unless-stopped \
  -p 80:8080 \
  -e APP_ENV=production \
  -e DB_HOST="$DB_HOST" \
  -e DB_PORT=3306 \
  -e DB_NAME=icloudems \
  -e DB_USER=icloudems \
  -e DB_PASS="$DB_PASS" \
  "$ECR_URI"

unset DB_PASS

for attempt in $(seq 1 30); do
  if curl -fsS http://127.0.0.1/health >/dev/null; then
    echo "iCloudEMS container health check passed"
    exit 0
  fi
  sleep 5
done

echo "iCloudEMS container health check failed" >&2
docker logs icloudems-erp >&2 || true
exit 1
