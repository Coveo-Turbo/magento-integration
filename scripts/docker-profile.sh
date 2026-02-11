CONTAINER=magento247-phpfpm-1     # change this to your container name
INTERVAL=5                     # seconds between samples
DURATION=$((60*60))            # 1 hour in seconds
END_TIME=$(( $(date +%s) + DURATION ))

echo "timestamp,mem_usage,mem_limit,mem_perc" > container_mem_log.csv

while [ $(date +%s) -lt $END_TIME ]; do
  docker stats --no-stream --format \
    "{{.MemUsage}},{{.MemPerc}}" "$CONTAINER" \
    | while IFS=',' read -r usage perc; do
        ts=$(date +"%Y-%m-%d %H:%M:%S")
        # usage looks like: "123MiB / 2GiB"
        mem_usage=$(echo "$usage" | awk -F'/' '{print $1}' | xargs)
        mem_limit=$(echo "$usage" | awk -F'/' '{print $2}' | xargs)
        echo "$ts,$mem_usage,$mem_limit,$perc" >> container_mem_log.csv
      done
  sleep "$INTERVAL"
done
