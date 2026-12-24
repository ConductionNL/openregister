import imaplib,email.utils,time,random
from email.message import EmailMessage
m=imaplib.IMAP4('127.0.0.1');m.login('noor','secret123')
people=[('Jeroen Smit','jeroen@gemeente-oost.nl'),('Fatima El-Amrani','fatima@conduction.nl'),('Henk Bakker','henk@bakker-bouw.nl'),('Sem de Jong','sem@conduction.nl'),('Priya Ganpat','priya@ganpat.dev'),('Annemarie de Vries','annemarie@vng.nl')]
subj=['Offerte zaaksysteem Q1','Agenda werkplek-overleg','Vraag over de Woo-verzoeken','Factuur november','Planning oplevering Dossiq','Re: Koppeling Pipelinq','Uitnodiging: sprintreview','Nieuwe medewerker per 1 januari','Testrapport toegankelijkheid','Notulen directieoverleg','Contract verlengen','Demo Filinq aanvragen','Reminder: urenregistratie','Security update Nextcloud','Terugbelverzoek']
now=time.time()
for i in range(24):
    n,a=people[i%len(people)]
    e=EmailMessage();e['From']=f'{n} <{a}>';e['To']='Noor de Vries <noor@conduction.nl>';e['Subject']=subj[i%len(subj)]+('' if i<15 else f' ({i})')
    e['Date']=email.utils.formatdate(now-i*3600*5);e['Message-ID']=f'<seed{i}@conduction.nl>'
    e.set_content(f'Hoi Noor,\n\nHierbij een bericht over {subj[i%len(subj)].lower()}. Laat je weten wat je ervan vindt?\n\nGroet,\n{n}')
    flags='(\\Seen)' if i>5 else ''
    if i in(1,4): flags='(\\Flagged)'
    m.append('INBOX',flags,imaplib.Time2Internaldate(now-i*3600*5),e.as_bytes())
e=EmailMessage();e['From']='Noor de Vries <noor@conduction.nl>';e['To']='jeroen@gemeente-oost.nl';e['Subject']='Re: Offerte zaaksysteem Q1';e['Date']=email.utils.formatdate(now-3600);e.set_content('Dank, ik kijk ernaar.')
m.append('Sent','(\\Seen)',None,e.as_bytes())
print(m.select('INBOX'));m.logout()
