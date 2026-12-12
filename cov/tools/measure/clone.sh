app=$1; br=development; case $app in openregister|thematiq|launchpad|pipelinq|dossiq) br=main;; esac
git clone -q --depth 1 --single-branch -b $br https://github.com/ConductionNL/$app.git $app 2>&1 | tail -1
