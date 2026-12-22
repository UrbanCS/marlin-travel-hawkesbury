export const $=s=>document.querySelector(s)
export const icon=n=>`<svg class="i" aria-hidden="true"><use href="icons.svg#${n}"/></svg>`
export const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))
export const topics={offers:"Meilleures offres du moment",ideas:"Idées de voyage",contests:"Concours",agency:"Promotions de votre agence"}
export async function api(action,data){
 const opts={cache:'no-store',credentials:'same-origin'}
 if(data)Object.assign(opts,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)})
 let r,j
 try{r=await fetch('./api/index.php?action='+action,opts);j=await r.json()}
 catch{throw Error('Connexion impossible. Vérifiez votre accès Internet et réessayez.')}
 if(!r.ok||j.error)throw Error(j.error||'Service temporairement indisponible.')
 return j
}
export function postHTML(p){
 return `<small>${esc(topics[p.category])}${p.expires?' · Jusqu’au '+esc(p.expires):''}</small><h3>${esc(p.title)}</h3><p>${esc(p.body)}</p>${p.url&&/^https:\/\/(www\.)?marlintravel\.ca\//i.test(p.url)?`<a class="link" href="${esc(p.url)}" target="_blank" rel="noopener">Voir les détails ${icon('arrow-up-right')}</a>`:''}`
}
