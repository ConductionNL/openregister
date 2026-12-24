#!/bin/bash
# Moved (Ruben, 17 Dec 2026): the cloud environment setup script lives in ConductionNL/.github at
# scripts/cloud-env/setup.sh. This redirect keeps old links and `bash ~/st/accounts/ENV-INSTALL.sh` working.
# Change the setup through a PR in ConductionNL/.github, not here.
curl -fsSL https://raw.githubusercontent.com/ConductionNL/.github/main/scripts/cloud-env/setup.sh | bash
