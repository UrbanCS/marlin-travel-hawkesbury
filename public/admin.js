import {$,esc,topics,api,postHTML} from './common.js'
import {mountAdminPoints} from './points.js'
const form=$('#publish'),fields=form.elements,sheet=$('#sheet')
let counts,draft,timer
function message(text){$('#feedback').textContent=text;clearTimeout(timer);timer=setTimeout(()=>$('#feedback').textContent='',9000)}
function audience(){
 const n=counts[fields.category.value]
 $('#audience').textContent=fields.send.checked?'Envoi à '+n+' appareil(s) abonné(s) à cette catégorie.':'Visible dans la section Promotions, sans notification.'
}
function tab(points){
 $('#editor').hidden=points;$('#pointsAdmin').hidden=!points
 $('#news').className=points?'link':'primary small';$('#loyalty').className=points?'primary small':'link'
 if(points)mountAdminPoints($('#pointsAdmin')).catch(e=>message(e.message))
}
$('#loyalty').onclick=()=>tab(true)
$('#news').onclick=()=>{tab(false);refresh()}
fields.category.innerHTML=Object.entries(topics).map(([id,name])=>`<option value="${id}">${name}</option>`).join('')
fields.category.onchange=fields.send.onchange=audience
const sources={offers:'Marlin Travel',ideas:'Hawkesbury'}
const localTime=seconds=>new Date(seconds*1000).toLocaleString('fr-CA',{timeZone:'America/Toronto',day:'numeric',month:'short',hour:'2-digit',minute:'2-digit'})
function renderSources(watch){
 const rows=Object.entries(sources).filter(([id])=>watch?.[id])
 $('#watch').hidden=!rows.length
 $('#sources').innerHTML=rows.map(([id,name])=>{
  const {checked,success,count,error,paused}=watch[id]
  const late=checked>0&&Date.now()/1000-checked>75*60
  const issue=late?'Aucune vérification depuis plus de 75 minutes.':error
  const health=issue?'À vérifier':success?'En service':'En attente'
  const last=checked?'Vérification du '+localTime(checked):'Première vérification en attente'
  const seen=success?`${Number(count)} fiche${count>1?'s':''}${error?' au dernier succès du '+localTime(success):''}`:''
  const action=paused?'Reprendre':'Mettre en pause'
  return `<div class="source">
    <div><h3>${name}</h3><small>${esc(topics[id])}</small></div>
    <div><strong class="${paused?'paused':issue||!success?'warning':''}">${paused?'En pause':health}</strong>
    <small>${esc(last)}${seen?' · '+esc(seen):''}</small>
    ${issue?`<small class="issue">${esc(issue)}</small>`:''}</div>
    <button type="button" data-category="${id}" data-pause="${!paused}" aria-label="${action} les alertes de ${name}">${action}</button>
  </div>`
 }).join('')
}
$('#reloadWatch').onclick=async e=>{
 const button=e.currentTarget
 button.disabled=true
 await refresh()
 button.disabled=false
}
$('#sources').onclick=async e=>{
 const button=e.target.closest('button[data-category]')
 if(!button)return
 const category=button.dataset.category,paused=button.dataset.pause==='true'
 button.disabled=true
 try{
  await api('watch',{category,paused})
  message('Alertes de '+sources[category]+(paused?' en pause.':' réactivées.'))
 }catch(err){message(err.message)}
 finally{
  await refresh()
  button.disabled=false
  $('#sources button[data-category="'+category+'"]')?.focus({preventScroll:true})
 }
}
async function refresh(){
 try{
 const state=await api('admin')
 $('#tools').hidden=!state.authenticated;$('#login').hidden=state.authenticated
 if(!state.authenticated)return
 counts=state.counts
 renderSources(state.watch)
 $('#stats').innerHTML=Object.entries({total:'Appareils abonnés',...topics}).map(([id,t])=>`<div><b>${Number(counts[id])}</b>${t}</div>`).join('')
 $('#history').innerHTML=state.posts.map(p=>`<article class="panel post">${p.automatic?'<small class="origin">Automatique</small>':''}${postHTML(p)}<p>${esc(new Date(p.created).toLocaleString('fr-CA',{timeZone:'America/Toronto'}))}</p>
 ${p.requested?`<p>Envois acceptés : ${Number(p.sent)} · Échecs : ${Number(p.failed)}</p>`:'<p>Sans notification</p>'}
 ${p.archived?'<small>Archivée</small>':`<button class="link" data-archive="${Number(p.id)}">Archiver</button>`}</article>`).join('')||'<p>Aucune publication.</p>'
 audience()
 }catch(e){message(e.message)}
}
$('#login').onsubmit=async e=>{
 e.preventDefault()
 try{await api('login',{password:e.target.elements.password.value});e.target.reset();await refresh()}catch(e){message(e.message)}
}
$('#logout').onclick=async()=>{try{await api('logout',{});location.reload()}catch(e){message(e.message)}}
$('#history').onclick=async e=>{
 const id=Number(e.target.dataset.archive)
 if(id&&confirm('Retirer cette publication des promotions ? Les alertes déjà envoyées ne seront pas rappelées.')){
 try{await api('archive',{id});await refresh()}catch(e){message(e.message)}
 }
}
form.onsubmit=e=>{
 e.preventDefault()
 draft=Object.fromEntries(new FormData(form));draft.send=fields.send.checked
 if(draft.url&&!/^https:\/\/(www\.)?marlintravel\.ca\//i.test(draft.url)){message('Utilisez une adresse HTTPS du site Marlin Travel.');return}
 $('#proof').innerHTML=postHTML(draft)
 $('#notice').textContent=$('#audience').textContent
 $('#publishNow').textContent=draft.send?'Publier et envoyer':'Publier sans alerte'
 sheet.showModal()
}
$('#cancel').onclick=()=>sheet.close()
$('#publishNow').onclick=async()=>{
 $('#publishNow').disabled=true;sheet.close();form.querySelector('button').disabled=true
 try{const result=await api('publish',{...draft,confirm:draft.send})
 message(draft.send?'Publication enregistrée. Envois acceptés : '+result.sent+' · Échecs : '+result.failed:'Publication enregistrée sans notification.')
 form.reset()
 }catch(e){message(e.message)}
 finally{$('#publishNow').disabled=false;form.querySelector('button').disabled=false;await refresh()}
}
refresh()
