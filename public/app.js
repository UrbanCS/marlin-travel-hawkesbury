import {$,icon,esc,topics,api,postHTML} from './common.js'
import {mountPoints} from './points.js'
const base='https://www.marlintravel.ca/fr/'
const office=base+'agences-de-voyages/hawkesbury/hawkesbury-42576'
const pages={accueil:['house','Accueil'],voyages:['briefcase-business','Mes voyages'],promotions:['star','Promotions'],contact:['user-round','Contact']}
const products=[
 ['plane','Forfaits vacances','forfaits-tout-inclus'],
 ['bed-double','Hôtels','trouver-un-hotel'],
 ['ship','Croisières','planifier-votre-croisiere'],
 ['tree-palm','Séjours tout inclus','forfaits-tout-inclus'],
 ['car-front','Location de voiture','location-voiture-meilleures-offres'],
 ['shield-check','Assurance voyage','assurance-voyage-transat-consultez-tous-nos-plans-et-regimes-disponibles']
]
const promos=[
 ['greece','Forfaits vedettes','nos-offres'],
 ['cruise','Croisières',products[2][2]],
 ['resort','Tout inclus',products[0][2]],
 ['beach','Dernière minute','moteur-de-reservation-de-voyage']
]
const load=(key,def=[])=>{try{return JSON.parse(localStorage.getItem('hw-'+key))??def}catch{return def}}
const save=(key,v)=>{try{localStorage.setItem('hw-'+key,JSON.stringify(v));return true}catch{toast('Stockage indisponible sur cet appareil.');return false}}
const row=(name,text,go)=>`<button class="row" data-go="${go}">${icon(name)}${text}${icon('chevron-right')}</button>`
const ext=(name,text,url)=>`<a class="row" href="${esc(url)}" target="_blank" rel="noopener">${icon(name)}${text}${icon('arrow-up-right')}</a>`
let timeout,installPrompt,feedData,subscription,registration
const sheet=$('#sheet')
function toast(text){clearTimeout(timeout);$('#toast').textContent=text;$('#toast').hidden=false;timeout=setTimeout(()=>$('#toast').hidden=true,3000)}
function show(title,html){
 $('#sheetbody').innerHTML='<h2 id="sheetTitle">'+title+'</h2>'+html
 if(!sheet.open)sheet.showModal()
 sheet.scrollTop=0
}
window.addEventListener('beforeinstallprompt',e=>{e.preventDefault();installPrompt=e})
const standalone=()=>navigator.standalone||matchMedia('(display-mode: standalone)').matches
const apple=/iPad|iPhone|iPod/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1)
const installButton=$('.installApp')
installButton.hidden=Boolean(standalone())
window.addEventListener('appinstalled',()=>{
 installPrompt=null
 installButton.hidden=true
 toast('Application installée.')
})
async function install(){
 if(installPrompt&&!standalone()){
  const prompt=installPrompt
  installPrompt=null
  sheet.close()
  try{await prompt.prompt();return}catch{ /* Le navigateur peut avoir retiré son invitation. */ }
 }
 show('Installer l’application',standalone()?'<p>L’application est déjà ouverte en mode autonome.</p>':`
 <h3>Sur iPhone ou iPad</h3><ol><li>Ouvrez cette page dans Safari.</li><li>Touchez ${icon('share')} Partager, puis « Sur l’écran d’accueil ».</li><li>Ajoutez l’application et ouvrez-la à partir de son icône.</li></ol>
 <h3>Sur Android</h3><p>Dans le menu ⋮ de Chrome, choisissez « Ajouter à l’écran d’accueil », puis « Installer ».</p>
 <h3>Sur ordinateur</h3><p>Dans Chrome ou Edge, utilisez l’option d’installation dans la barre d’adresse ou le menu du navigateur.</p>`)
}
$('#nav').innerHTML=Object.entries(pages).map(([key,[i,label]])=>`<a href="#${key}">${icon(i)}${label}</a>`).join('')
$('#services').innerHTML=products.map(([i,title,path])=>`<a class="service" href="${base+path}" target="_blank" rel="noopener">${icon(i)}<span>${title}</span></a>`).join('')
$('#team').innerHTML=[['Manon Lacelle-Lacroix',43284],['Kim Morrow',56372],['Jackie Gibeault',43282],['Barbara Egloff',80921]].map(([name,id])=>ext('user-round',name,office.replace('hawkesbury-42576','295-main-street-west-suite-a-42576')+'/agents/'+id)).join('')
function cards(){
 const favorites=load('saved')
 const card=([id,name,path])=>`<article class="promo"><img alt="" src="img/${id}.webp"><a target="_blank" rel="noopener" href="${base+path}">${name}${icon('chevron-right')}</a><button class="fav" data-save="${id}" aria-label="${name} dans mes favoris" aria-pressed="${favorites.includes(id)}">${icon('heart')}</button></article>`
 $('#preview').innerHTML=$('#allpromos').innerHTML=promos.map(card).join('')
 $('#saved').innerHTML=promos.filter(([id])=>favorites.includes(id)).map(card).join('')||`<div class="empty">${icon('heart')}<h3>Gardez vos idées de voyage</h3><p>Touchez le cœur d’une promotion pour la retrouver ici.</p><a class="link" href="#promotions">Voir les promotions</a></div>`
}
function trips(){
 const list=load('trips')
 $('#trips').innerHTML=(list.length?'<h2>Mon calendrier</h2>'+list.map((t,i)=>`<div class="row">${icon('calendar-days')}<div>${esc(t.name)}<small>${esc(new Date(t.date+'T12:00:00').toLocaleDateString('fr-CA',{dateStyle:'long'}))}</small></div><button class="round dark" data-delete="${i}" aria-label="Retirer ${esc(t.name)}">${icon('trash-2')}</button></div>`).join(''):`<div class="empty">${icon('briefcase-business')}<h3>Où partez-vous ensuite&nbsp;?</h3><p>Ajoutez une destination et votre date de départ.</p><button class="link" data-go="new">Ajouter un voyage</button></div>`)+
 '<p>Vos voyages et favoris sont enregistrés sur cet appareil uniquement. Pour vérifier une réservation, <a class="link" href="#contact">communiquez avec l’agence.</a></p>'
}
function route(){
 const [key,pid]=location.hash.slice(1).split('/')
 const id=Object.hasOwn(pages,key)?key:'accueil'
 sheet.close()
 for(const k of Object.keys(pages)){
  $('#'+k).hidden=k!==id
  const a=$('#nav a[href="#'+k+'"]')
  if(id===k)a.setAttribute('aria-current','page');else a.removeAttribute('aria-current')
 }
 document.title=pages[id][1]+' | Marlin Travel Hawkesbury'
 window.scrollTo(0,0)
 if(id==='voyages'){trips();mountPoints($('#points')).catch(()=>{})}
 if(id==='promotions')feed(pid)
 if(key==='notifications')alerts()
}
function renderBell(unread){
 const bell=$('.bell')
 bell.classList.toggle('on',unread)
 bell.setAttribute('aria-label',unread?'Mes notifications, nouvelle alerte':'Mes notifications')
}
function syncBell(){
 navigator.serviceWorker?.controller?.postMessage({type:'bell:sync'})
}
function clearBell(){
 renderBell(false)
 navigator.serviceWorker?.controller?.postMessage({type:'bell:read'})
}
if('serviceWorker' in navigator){
 navigator.serviceWorker.addEventListener('message',e=>{
  if(e.data?.type==='bell:state')renderBell(e.data.unread===true)
 })
 navigator.serviceWorker.addEventListener('controllerchange',syncBell)
 window.addEventListener('pageshow',syncBell)
}
function alerts(){sheet.close();if($('#accueil').hidden){location.hash='notifications';return}
 $('#alerts').scrollIntoView({block:'center'});$('#options input').focus({preventScroll:true})}
function newTrip(){
 show('Ajouter un voyage',`<form id="addTrip" class="fields"><label>Destination<input name="destination" maxlength="65" required placeholder="Ex. Lisbonne"></label><label>Date de départ<input type="date" name="depart" required></label><p>Cette note personnelle sera enregistrée sur votre appareil.</p><button class="primary">Enregistrer</button></form>`)
 $('#addTrip').onsubmit=e=>{e.preventDefault()
 const {destination,depart}=e.target.elements
 if(!destination.value.trim())return destination.focus()
 save('trips',[...load('trips'),{name:destination.value.trim(),date:depart.value}].sort((a,b)=>a.date.localeCompare(b.date)))
 sheet.close();trips()}
}
function search(){
 show('Rechercher un voyage',`<form id="finder" class="fields"><label>Que cherchez-vous ?<input type="search" id="query" placeholder="Croisière, vol, hôtel…" autocomplete="off"></label><div id="results"></div></form>`)
 const pool=[...products,['plane','Vols','reserver-un-vol'],['star','Offres et promotions','nos-offres']]
 const norm=s=>s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'')
 let render=()=>{
  const q=norm($('#query').value.trim())
  const matches=pool.filter(p=>norm(p[1]).includes(q))
  $('#results').innerHTML=matches.map(([i,n,path])=>ext(i,n,base+path)).join('')+
   (!matches.length?'<p>Pour chercher une destination ou choisir vos dates, utilisez le moteur de recherche de notre agence.</p>':'')+ext('search','Recherche à Hawkesbury',office)
 }
 $('#query').oninput=render;$('#finder').onsubmit=e=>{e.preventDefault();$('#results a')?.click()};render();$('#query').focus()
}
function privacy(){show('Confidentialité',`<h3>Vos alertes</h3><p>En activant les notifications, vous acceptez de recevoir les messages promotionnels de Marlin Travel Hawkesbury dans les catégories cochées. L’agence conserve votre abonnement Web Push et vos choix pour acheminer les alertes via le fournisseur de votre navigateur. Utilisez « Me désabonner » dans l’application pour retirer votre consentement.</p><h3>Vos données</h3><p>Les voyages et favoris restent sur cet appareil. Si vous utilisez le programme de fidélité, l’agence conserve votre identifiant de membre, les références des factures, les dates, les statuts et les points. Ne communiquez jamais votre code d’accès à un tiers.</p><p>Pour toute demande concernant vos renseignements, contactez Marlin Travel Hawkesbury, 295 Main Street West, bureau A, Hawkesbury (Ontario) K6A 0B3.</p><a href="#contact" class="link">Joindre l’agence</a><br><a href="./credits.txt" class="link" target="_blank" rel="noopener">Crédits et licences</a>`)}
function menu(){show('Marlin Travel',row('search','Rechercher un voyage','search')+row('bell','Mes notifications','alerts')+row('download','Installer l’application','install')+row('share','Partager l’application','share')+ext('map-pin','Agence de Hawkesbury',office)+row('shield-check','Confidentialité','privacy'))}
async function share(){
 const url=new URL('./',location.href).href
 if(navigator.share)try{await navigator.share({title:'Marlin Travel Hawkesbury',url});return}catch(e){if(e.name==='AbortError')return}
 try{await navigator.clipboard.writeText(url);sheet.close();toast('Lien copié.')}catch{show('Partager',`<p>${esc(url)}</p>`)}
}
const actions={menu,search,new:newTrip,install,alerts:()=>{clearBell();alerts()},privacy,share,close:()=>sheet.close()}
document.addEventListener('click',e=>{
 if(e.target===sheet||e.target.closest('dialog a'))sheet.close()
 const b=e.target.closest('button')
 if(!b)return
 const d=b.dataset
 if(d.go)actions[d.go]?.()
 if(d.save){
 const a=load('saved'),was=a.includes(d.save)
 if(save('saved',was?a.filter(x=>x!==d.save):[...a,d.save]))toast(was?'Favori retiré':'Ajouté à Mes voyages')
 cards()
 }
 if(d.delete!=null){
 const list=load('trips')
 show('Retirer ce voyage ?',`<p>${esc(list[d.delete].name)} sera retiré de votre calendrier sur cet appareil.</p><div class="actions"><button class="primary" id="removeTrip">Retirer</button><button class="link" data-go="close">Annuler</button></div>`)
 $('#removeTrip').onclick=()=>{list.splice(Number(d.delete),1);save('trips',list);sheet.close();trips()}
 }
})

const status=$('#pushStatus'),activate=$('#activate'),cancel=$('#unsubscribe')
const selected=()=>[...document.querySelectorAll('#options :checked')].map(n=>n.value)
$('#options').innerHTML=Object.entries(topics).map(([id,label])=>`<label><input type="checkbox" value="${id}" ${load('topics',Object.keys(topics)).includes(id)?'checked':''}>${label}</label>`).join('')
function updateControls(){
 const on=!!subscription&&!!load('subscribed',false)
 activate.textContent=on?'Enregistrer mes choix':'Activer les notifications'
 cancel.hidden=!subscription
 if(apple&&!standalone())activate.textContent='Installer pour recevoir les alertes'
}
async function feed(pid){
 try{
  feedData=await api('feed')
  $('#posts').innerHTML=feedData.posts.map(p=>`<article id="post-${Number(p.id)}" class="panel post">${postHTML(p)}</article>`).join('')
  if(pid&&/^\d+$/.test(pid)&&!$('#promotions').hidden){
   const target=$('#post-'+pid)
   if(target)target.scrollIntoView({block:'center'});else toast('Cette offre n’est plus disponible.')
  }
 }catch{$('#posts').innerHTML='<p>Les nouvelles de l’agence sont indisponibles pour le moment.</p>'}
}
async function setup(){
 try{
 if('serviceWorker' in navigator){
  await navigator.serviceWorker.register('./sw.js')
  registration=await navigator.serviceWorker.ready
  syncBell()
  if(registration.pushManager)subscription=await registration.pushManager.getSubscription()
 }
 }catch{status.textContent='Impossible de préparer les alertes. Rechargez la page.'}
 updateControls()
}
function busy(v){activate.disabled=cancel.disabled=v}
$('#subscribe').onsubmit=async e=>{
 e.preventDefault()
 if(!selected().length){status.textContent='Cochez au moins une catégorie.';return}
 if(apple&&!standalone())return install()
 if(!('Notification' in window)||!('PushManager' in window)||!('serviceWorker' in navigator)){
  status.textContent='Ce navigateur ne permet pas les alertes. Essayez Chrome sur Android ou Safari sur iPhone (iOS 16.4 ou plus récent).';return
 }
 busy(true)
 try{
  const permission=await Notification.requestPermission()
  if(permission!=='granted'){status.textContent=permission==='denied'?'Autorisez les notifications dans les réglages de cet appareil ou du navigateur.':'Autorisation non accordée.';return}
  status.textContent='Enregistrement en cours…'
  if(!registration)await setup()
  if(!feedData?.ready)await feed()
  if(!registration||!feedData?.ready)throw Error('Le service d’alertes est indisponible. Réessayez plus tard.')
  const key=feedData.publicKey.replace(/-/g,'+').replace(/_/g,'/')
  const bytes=Uint8Array.from(atob(key+'='.repeat((4-key.length%4)%4)),c=>c.charCodeAt(0))
  subscription=await registration.pushManager.getSubscription()||await registration.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:bytes})
  const categories=selected()
  await api('subscribe',{subscription,categories})
  save('topics',categories);save('subscribed',true)
  status.textContent='Vos notifications sont activées et vos choix sont enregistrés.'
 }catch(err){status.textContent=err instanceof DOMException?'Impossible d’activer les alertes. Vérifiez vos réglages et votre connexion.':err.message}
 finally{busy(false);updateControls()}
}
cancel.onclick=async()=>{
 busy(true)
 try{await api('unsubscribe',{subscription});await subscription.unsubscribe();subscription=null;clearBell();save('subscribed',false);save('topics',[]);document.querySelectorAll('#options input').forEach(n=>n.checked=false);status.textContent='Vous ne recevrez plus de notifications sur cet appareil.'}
 catch{status.textContent='Désabonnement incomplet. Vérifiez votre connexion et réessayez.'}
 finally{busy(false);updateControls()}
}
window.addEventListener('hashchange',route)
window.addEventListener('online',()=>feed())
document.addEventListener('visibilitychange',()=>{if(!document.hidden){syncBell();feed()}})
cards();route();updateControls();setup()
if($('#promotions').hidden)feed()
