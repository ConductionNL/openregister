app=$1; br=main  # every fleet app develops on main since 12 Dec 2026
git clone -q --depth 1 --single-branch -b $br https://github.com/ConductionNL/$app.git $app 2>&1 | tail -1
