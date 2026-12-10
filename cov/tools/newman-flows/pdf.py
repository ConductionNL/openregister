def minimal_pdf(text="Besluit op aanvraag van Jan Jansen, Dorpsstraat 1, Demostad."):
    objs=["<< /Type /Catalog /Pages 2 0 R >>","<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
      "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>",None,
      "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>"]
    s="BT /F1 12 Tf 72 770 Td (%s) Tj ET"%text
    objs[3]="<< /Length %d >>\nstream\n%s\nendstream"%(len(s),s)
    out="%PDF-1.4\n"; offs=[]
    for i,o in enumerate(objs):
        offs.append(len(out)); out+="%d 0 obj\n%s\nendobj\n"%(i+1,o)
    x=len(out); out+="xref\n0 %d\n0000000000 65535 f \n"%(len(objs)+1)
    for o in offs: out+="%010d 00000 n \n"%o
    out+="trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n"%(len(objs)+1,x)
    return out
if __name__=='__main__': open('t.pdf','w').write(minimal_pdf())
