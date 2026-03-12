# Coveo Connector Configuration (Mitre 10 Dev)

> Exported from `core_config_data` on 2026-03-12

## General Configuration

| Setting | Path | Value |
|---------|------|-------|
| Enabled | `coveoconnector/general/enable` | `1` (Yes) |
| Platform URL | `coveoconnector/general/platform_url` | `https://platform-au.cloud.coveo.com` |
| Push API URL | `coveoconnector/general/push_api_url` | `https://api-au.cloud.coveo.com/push/v1/` |
| Organization ID | `coveoconnector/general/organization_id` | `mitre10nonproduction19y7loh9m` |
| Source ID | `coveoconnector/general/source_id` | `mitre10nonproduction19y7loh9m-xxxx` |
| API Key | `coveoconnector/general/api_key` | *(encrypted – not shown)* |
| Use Product Variants | `coveoconnector/general/use_product_variants` | `0` (No) |
| Sync Enabled Products Only | `coveoconnector/general/sync_enabled_only` | `1` (Yes) |
| Tracking ID | `coveoconnector/general/tracking_id` | `mitre10-staging2` |
| Search Token Endpoint | `coveoconnector/general/search_token_endpoint` | `rest/V1/coveo/token` |
| Coveo Search Token Endpoint | `coveoconnector/general/coveo_search_token_endpoint` | `rest/V1/coveo/token` |

## Multi-Store Sync Settings

| Setting | Path | Value |
|---------|------|-------|
| Primary Store View | `coveoconnector/store_sync_tab/primary_store_view` | `1` |

## Category Filter Settings

| Setting | Path | Value |
|---------|------|-------|
| Enable Category Filtering | `coveoconnector/category_filter_tab/category_filter_enabled` | `0` (No) |
| ec_category Trim From Start | `coveoconnector/category_filter_tab/ec_category_trim_start` | `1` |
| ec_category Trim From End | `coveoconnector/category_filter_tab/ec_category_trim_end` | `0` |

## Data Index

| Setting | Path | Value |
|---------|------|-------|
| Enable Product Data Index | `coveoconnector/data_index_tab/enable_product_data_index` | `1` (Yes) |
| Full Sync Batch Size | `coveoconnector/data_index_tab/full_sync_batch` | *(not set – default 500)* |
| Full Sync Frequency | `coveoconnector/data_index_tab/full_sync_frequency` | *(not set)* |
| Full Sync Start Time | `coveoconnector/data_index_tab/full_sync_time` | `00:00:00` |
| Delta Sync Batch Size | `coveoconnector/data_index_tab/delta_sync_batch` | *(not set – default 500)* |
| Delta Sync Frequency | `coveoconnector/data_index_tab/delta_sync_frequency` | *(not set)* |
| Delta Sync Start Time | `coveoconnector/data_index_tab/delta_sync_time` | `00:00:00` |

## Enrichment

| Setting | Path | Value |
|---------|------|-------|
| Enable Stock Availability | `coveoconnector/enrichment/enable_stock_availability` | `1` (Yes) |

## Debug

| Setting | Path | Value |
|---------|------|-------|
| Debug Mode | `coveoconnector/debug_tab/debug_mode` | `1` (Yes) |
| Enable Email on Delta | `coveoconnector/debug_tab/enable_email_delta` | `0` (No) |
| Email Template | `coveoconnector/debug_tab/email_template` | `coveoconnector_debug_tab_email_template` |
| Sender Name | `coveoconnector/debug_tab/sender_name` | *(not set)* |
| Sender Email | `coveoconnector/debug_tab/sender_email` | *(not set)* |
| Receiver Email | `coveoconnector/debug_tab/receiver_email` | *(not set)* |
| Test Product Limit | `coveoconnector/debug_tab/test_product_limit` | *(not set)* |

## Field Configuration – Fields to Map

The following product attributes are synced to Coveo:

```
name, sku, description, short_description, price, special_price, image, thumbnail,
category_ids, url_key, visibility, meta_description, brand, size, percent_recycled,
apn, abrasive_paper_size, accessory_slot_size, accuracy, adhesion_strength,
air_consumption, air_inlet, air_volume, amasty_label, area_coverage,
assembly_required, avg_flush_l, bar_length, battery_charge_time, battery_included,
battery_required, battery_runtime, battery_size, battery_type, battery_voltage,
bazaarvoice_rating, beam_distance, beats_per_minute, belt_clip, belt_size,
belt_speed, bit_holder, blade_size, bore_size, bristle_material, brush_size,
cabinets, capacity, care_instructions, cartridge_size, page_no, bag_capacity,
chain_length, chalk_included, charge_time, charging_time, chuck_size, chuck_type,
clamping_pressure, colour, colour_temperature, compressor_type, connection_type,
connectivity, ihg_container_type, ihg_container_volume, contains_latex,
control_type, cooking_surface_material, cord_length, cut_size, cut_type,
cutting_depth, cutting_width, depth, design, diameter, diameter_imperial,
dimensions, disc_size, disc_speed, disclaimer, disposable, door_thickness,
drill_type, drive_type, is_supplier_product, dropship_type, eco_friendly,
effective_cover_size, energy_consumption, energy_rating, energy_registration_number,
engine_cc, engine_type, fastener_head_type, fastening_torque, flow_rate,
flow_rate_l_m_hand_shower, flow_rate_l_m_overhead_shower, for_use_with, fuel_mix,
fuel_type, full_flush_l, gender, globe_base, bulb_type, globe_type, grinder_type,
half_flush_l, heat_resistant, height, holesaw_size, hose_length, hot_spot_number,
hotspot_description, hotspot_video, hypoallergenic, image_label, impact_rate,
input_power, insulated, insulation_grade, is_hide_label, lamp_life, length,
line_space, load_capacity_kg, lock_type, lockable, m10_sku, machine_washable,
mass, material, max_air_velocity, max_cutting_diameter, max_engine_performance,
max_engine_speed, max_fastening_torque, max_flow_rate, max_jaw_opening,
max_jaw_width, max_joist_spacing, max_power, max_pressure, max_pushing_force,
max_running_time, max_torque, max_ventilating_pressure, measurement_accuracy,
measurement_range, nap, nonslip_grip, number_of_pieces, numeral, orbit_diameter,
oscillations_per_minute, overall_dimensions, overload_protection, pack,
pack_quantity, pad_size, paint_type, place_setting, power_input, power_output,
power_rating, pressure, price_label, primary_colour, product_capacity,
product_code, flag, product_template, r_value, range,
ratio_of_petrol_and_oil, recoat_time, recommended_surfaces, recommended_use,
resolution, roof_type, rotations_per_minute, runtime, sheen, paper_size,
shoe_size, side_burner, skin_only, smart_home, sole_material, species,
speed_control, style, tpi, table_size, table_tilt_range, taphole, temperature,
temperature_gauge, temperature_range, base, tongue_color, tooth_count, torque,
torque_setting, dry_time, treatment_type, type, uom_abbr, uom_full, uom_price,
uv_resistant, voc_content, vibration_level, video_resolution, voltage, volume,
wels_rating, wels_rating_hand_shower, wels_rating_overhead_shower,
registration_number, warming_rate_material, warranty, water_consumption,
water_pressure, weight, weight_capacity, wheel_size, width, wind_rating,
works_with, kw_rating, ph, skuv_battery_voltage, teeth_per_inch
```

---

*All settings are at `default` scope (scope_id = 0) unless otherwise noted.*
*Admin path: Stores > Configuration > Coveo > Coveo Connector*

## Import Into Another Environment

To apply this configuration to another Magento instance, run the following inside the Docker container (or adjust credentials as needed):

```sql
-- Run via: docker compose exec -T db mysql -u magento2 -pmagento2 magento2

-- General
INSERT INTO core_config_data (scope, scope_id, path, value) VALUES
  ('default', 0, 'coveoconnector/general/enable', '1'),
  ('default', 0, 'coveoconnector/general/platform_url', 'https://platform-au.cloud.coveo.com'),
  ('default', 0, 'coveoconnector/general/push_api_url', 'https://api-au.cloud.coveo.com/push/v1/'),
  ('default', 0, 'coveoconnector/general/organization_id', 'mitre10nonproduction19y7loh9m'),
  ('default', 0, 'coveoconnector/general/source_id', '<YOUR_LOCAL_SOURCE_ID>'),
  ('default', 0, 'coveoconnector/general/use_product_variants', '0'),
  ('default', 0, 'coveoconnector/general/sync_enabled_only', '1'),
  ('default', 0, 'coveoconnector/general/tracking_id', 'mitre10-staging2'),
  ('default', 0, 'coveoconnector/general/search_token_endpoint', 'rest/V1/coveo/token'),
  ('default', 0, 'coveoconnector/general/coveo_search_token_endpoint', 'rest/V1/coveo/token'),
  -- NOTE: Set the API key via Admin > Stores > Configuration (it is encrypted with env.php crypt key)
  -- ('default', 0, 'coveoconnector/general/api_key', '<ENCRYPTED_VALUE>'),

  -- Multi-Store
  ('default', 0, 'coveoconnector/store_sync_tab/primary_store_view', '1'),

  -- Category Filter
  ('default', 0, 'coveoconnector/category_filter_tab/category_filter_enabled', '0'),
  ('default', 0, 'coveoconnector/category_filter_tab/ec_category_trim_start', '1'),
  ('default', 0, 'coveoconnector/category_filter_tab/ec_category_trim_end', '0'),

  -- Data Index
  ('default', 0, 'coveoconnector/data_index_tab/enable_product_data_index', '1'),
  ('default', 0, 'coveoconnector/data_index_tab/full_sync_time', '00,00,00'),
  ('default', 0, 'coveoconnector/data_index_tab/delta_sync_time', '00,00,00'),

  -- Enrichment
  ('default', 0, 'coveoconnector/enrichment/enable_stock_availability', '1'),

  -- Debug
  ('default', 0, 'coveoconnector/debug_tab/debug_mode', '1'),
  ('default', 0, 'coveoconnector/debug_tab/enable_email_delta', '0'),
  ('default', 0, 'coveoconnector/debug_tab/email_template', 'coveoconnector_debug_tab_email_template')
ON DUPLICATE KEY UPDATE value = VALUES(value);
```

> **Note:** The API key is encrypted with the target environment's `crypt/key` from `app/etc/env.php`. Set it via the Magento Admin UI or use `bin/magento config:sensitive:set coveoconnector/general/api_key <PLAINTEXT_KEY>` so Magento encrypts it automatically.
> 
> After importing, flush config cache: `bin/magento cache:flush config`
