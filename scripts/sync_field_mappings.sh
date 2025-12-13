#!/bin/bash

HOST_FROM="1.ent-izd7dnu5hj7jm-staging3-nf5kgsq@ssh.ap-3.magento.cloud"
HOST_TO="1.ent-izd7dnu5hj7jm-staging3-nf5kgsq@ssh.ap-3.magento.cloud"

FIELDS=$(ssh "${HOST_FROM}" "php bin/magento config:show coveoconnector/field_configuration_tab/fields_to_map")
ssh "${HOST_TO}" "php bin/magento config:set coveoconnector/field_configuration_tab/fields_to_map '$FIELDS' && php bin/magento cache:flush"
