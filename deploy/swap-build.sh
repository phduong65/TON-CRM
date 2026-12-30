#!/bin/bash
# Chạy TRÊN SERVER: tráo public/build.new (vừa tải lên) vào public/build mà site không lúc nào thiếu file.
# Gọi từ deploy-ssh.sh:  ssh ... 'bash -s -- <thư mục public>' < deploy/swap-build.sh
# Thứ tự bắt buộc: chuyển hết assets vào trước, manifest.json tráo SAU CÙNG (mv cùng ổ đĩa là thao tác nguyên tử).
set -euo pipefail

PUBLIC="$1"
KEEP_DAYS="${KEEP_DAYS:-14}"
NEW="$PUBLIC/build.new"
CUR="$PUBLIC/build"

# Tải lên dở dang thì dừng, bản đang chạy giữ nguyên.
[ -s "$NEW/manifest.json" ] || { echo "Thiếu manifest.json trong bản build mới, giữ nguyên bản đang chạy."; exit 1; }
files="$(grep -oE '"assets/[^"]+"' "$NEW/manifest.json" | tr -d '"' | sort -u)"
[ -n "$files" ] || { echo "manifest.json không có file nào, giữ nguyên bản đang chạy."; exit 1; }
for f in $files; do
    [ -s "$NEW/$f" ] || { echo "Thiếu $f trong bản build mới, giữ nguyên bản đang chạy."; exit 1; }
done

mkdir -p "$CUR/assets"
find "$NEW/assets" -type f -exec touch {} +
mv -f "$NEW"/assets/* "$CUR/assets/"
mv -f "$NEW/manifest.json" "$CUR/manifest.json"
rm -rf "$NEW"

# File bản cũ giữ lại KEEP_DAYS ngày cho các trang đang mở, rồi mới dọn. File bản hiện tại vừa được touch nên không bị xoá.
find "$CUR/assets" -type f -mtime +"$KEEP_DAYS" -delete
echo "Đã tráo public/build."
