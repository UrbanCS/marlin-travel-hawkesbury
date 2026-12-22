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
async function refresh(){
 try{
 const state=await api('admin')
 $('#tools').hidden=!state.authenticated;$('#login').hidden=state.authenticated
 if(!state.authenticated)return
 counts=state.counts
 $('#stats').innerHTML=Object.entries({total:'Appareils abonnés',...topics}).map(([id,t])=>`<div><b>${Number(counts[id])}</b>${t}</div>`).join('')
 $('#history').innerHTML=state.posts.map(p=>`<article class="panel post">${postHTML(p)}<p>${esc(new Date(p.created).toLocaleString('fr-CA',{timeZone:'America/Toronto'}))}</p>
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
