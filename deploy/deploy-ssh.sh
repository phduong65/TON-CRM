#!/bin/bash
# Deploy HRM lên cPanel từ máy local qua SSH (không cần GitHub Actions).
# Chạy từ thư mục source/ (Git Bash):  bash deploy/deploy-ssh.sh
# Quy trình + lưu ý: docs/05-deployment/DEPLOY-HRM.md
set -euo pipefail

HOST="${DEPLOY_HOST:-ghf58-22141.azdigihost.com}"
PORT="${DEPLOY_PORT:-2210}"
USER_="${DEPLOY_USER:-lhbrveqg}"
KEY="${DEPLOY_KEY:-$HOME/.ssh/tontask_cpanel}"
APP_URL="${DEPLOY_APP_URL:-https://hr.toncapital.net}"
REMOTE_APP="hr.toncapital.net/source"

[ -f "$KEY" ] || { echo "Không thấy SSH key: $KEY"; exit 1; }
cd "$(dirname "$0")/.."

# Code trên server lấy bằng `git reset --hard origin/main` => phải push trước, không được còn thay đổi chưa commit.
if [ -n "$(git status --porcelain)" ] && [ "${ALLOW_DIRTY:-0}" != "1" ]; then
    echo "Còn thay đổi chưa commit — commit + push trước (hoặc ALLOW_DIRTY=1 nếu chắc chắn)."; exit 1
fi
git fetch -q origin main
[ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ] || { echo "HEAD local khác origin/main — push trước."; exit 1; }

SSH_OPTS="-i $KEY -o BatchMode=yes -o ServerAliveInterval=15 -o ServerAliveCountMax=40"
TARGET="$USER_@$HOST"

echo "▶ Build assets"
npm run build

echo "▶ Đẩy script deploy + public/build"
scp $SSH_OPTS -P "$PORT" deploy/deploy.sh "$TARGET:deploy-hr.sh"
# Tải vào build.new rồi mới tráo: không xoá public/build đang chạy, nếu không site báo lỗi trong lúc tải.
ssh $SSH_OPTS -p "$PORT" "$TARGET" "rm -rf ~/$REMOTE_APP/public/build.new && mkdir -p ~/$REMOTE_APP/public/build.new"
tar -C public/build -cf - . | ssh $SSH_OPTS -p "$PORT" "$TARGET" "tar -C ~/$REMOTE_APP/public/build.new -xf -"
ssh $SSH_OPTS -p "$PORT" "$TARGET" "bash -s -- ~/$REMOTE_APP/public" < deploy/swap-build.sh

echo "▶ Chạy deploy trên server (backup DB → git reset → composer → migrate → cache)"
ssh $SSH_OPTS -p "$PORT" "$TARGET" 'bash ~/deploy-hr.sh'

echo "▶ Kiểm tra $APP_URL"
code="$(curl -s -o /dev/null -w '%{http_code}' -m 60 "$APP_URL/login" || true)"
[ "$code" = "200" ] && echo "✔ Deploy xong, /login trả 200." || { echo "✖ /login trả '$code' — xem storage/logs trên server."; exit 1; }
