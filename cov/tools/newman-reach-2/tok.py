import requests,json
t={}
for who,u,pw in [('admin','admin','admin'),('user','newman-reach-user','Newman-Reach-User-2026!')]:
    r=requests.get('http://localhost:8080/ocs/v2.php/core/getapppassword?format=json',auth=(u,pw),headers={'OCS-APIRequest':'true'})
    t[who]=r.json()['ocs']['data']['apppassword']
json.dump(t,open('/root/stack/probe/tokens.json','w'))
