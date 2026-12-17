names=(Anna Bram Chantal Daan Esther Femke Gerrit Hanneke Ivo Jolien Koen Lotte Maarten Nienke Olaf Petra Quirijn Rosa Sander Tess Uwe Vera)
fam=(Jansen deVries Bakker Visser Smit Meijer deBoer Mulder deGroot Bos)
i=0
for n in "${names[@]}"; do f=${fam[$((i%10))]}; i=$((i+1))
printf 'BEGIN:VCARD\nVERSION:3.0\nUID:seed-%s\nFN:%s %s\nN:%s;%s;;;\nORG:Bedrijf %s BV\nTITLE:Adviseur\nEMAIL;TYPE=WORK:%s.%s@voorbeeld.nl\nTEL;TYPE=CELL:+31 6 12 34 56 %02d\nEND:VCARD\n' $i $n $f $f $n $i ${n,,} ${f,,} $i | curl -s -u admin:admin -X PUT -H 'Content-Type: text/vcard' --data-binary @- -o /dev/null -w '%{http_code} ' http://127.0.0.1:8099/remote.php/dav/addressbooks/users/admin/contacts/seed-$i.vcf
done
