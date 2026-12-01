const CATS=["Phones & electronics","Keys & cards","Bags","Clothing","Books & notes","Bottles & lunchboxes","Other"];
const LOCS=["Main library","Student union","Science building","Engineering block","Sports complex","Cafeteria","Lecture hall","Hostels","Bus stop","Other"];
const $=s=>document.querySelector(s);
const iso=d=>{const x=new Date();x.setDate(x.getDate()-d);return x.toISOString().slice(0,10)};
const esc=s=>String(s).replace(/[&<>"]/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"}[c]));
const STATUS={pending:"Pending",approved:"Approved",rejected:"Not approved"};
let items=[],claims={mine:[],incoming:[]},filter="all",me=null,mode="in",step=1,claimItem=0,admTab="overview",admQ="",admSt="all",adm={claims:[],items:[],users:[],sms:[]},logo=null;

/* ---- talking to the server ---- */
async function api(path,method="GET",body){
  let r;
  try{r=await fetch("api/index.php?route="+encodeURIComponent(path),{method,credentials:"same-origin",headers:body?{"Content-Type":"application/json"}:{},body:body?JSON.stringify(body):undefined})}
  catch(e){throw new Error("Can’t reach the server. Open the app at http://localhost/… (not by double-clicking the file) and make sure Apache and MySQL are running.")}
  let data=null;try{data=await r.json()}catch(e){}
  if(!data)throw new Error("The server did not send data. Check that PHP is running and the page is opened through the web server.");
  if(!r.ok)throw new Error(data.error||"Something went wrong. Try again.");
  return data;
}

/* ---- sign in, create account, reset, admin login ---- */
function setMode(m){
  mode=m;step=1;const up=m==="up",rs=m==="reset",ad=m==="admin",au=m==="adminup";
  $("#tabIn").setAttribute("aria-selected",m==="in");$("#tabUp").setAttribute("aria-selected",up);
  $("#nameRow").hidden=!(up||au);$("#phoneRow").hidden=!(up||au);$("#acRow").hidden=!au;$("#codeRow").hidden=true;$("#passRow").hidden=rs;
  $("#aErr").textContent="";$("#fgtRow").hidden=rs||up||au;$("#admRow").hidden=m!=="in";$("#admUpRow").hidden=!ad;$("#backRow").hidden=!(rs||ad||au);
  $("#aTitle").textContent=up?"Create your account":rs?"Reset your password":ad?"Admin sign in":au?"Create admin account":"Welcome back";
  $("#aHint").textContent=up?"Use your campus email and a phone number we can text.":rs?"Enter your account email. We’ll text you a 6-digit code.":ad?"For administrators only.":au?"You need the admin code that was set in the .env file (ADMIN_SIGNUP_CODE).":"Sign in with your email and password.";
  $("#aBtn").textContent=up?"Create account":rs?"Send code":ad?"Sign in as admin":au?"Create admin account":"Sign in";
  $("#passLbl").textContent="Password";$("#aPass").autocomplete=(up||au)?"new-password":"current-password";
}
function resetStep2(){
  step=2;$("#codeRow").hidden=false;$("#passRow").hidden=false;$("#passLbl").textContent="New password";
  $("#aPass").autocomplete="new-password";$("#aHint").textContent="Enter the code we texted you and choose a new password.";$("#aBtn").textContent="Reset password";
}
$("#tabIn").onclick=()=>setMode("in");$("#tabUp").onclick=()=>setMode("up");
$("#forgot").onclick=()=>setMode("reset");$("#backSign").onclick=()=>setMode("in");$("#adminLink").onclick=()=>setMode("admin");$("#adminUpLink").onclick=()=>setMode("adminup");
$("#aForm").onsubmit=async e=>{
  e.preventDefault();
  const err=$("#aErr"),email=$("#aEmail").value.trim().toLowerCase(),pw=$("#aPass").value,btn=$("#aBtn");
  err.textContent="";btn.disabled=true;
  try{
    if(mode==="reset"){
      if(step===1){await api("/reset/request","POST",{email});resetStep2()}
      else{await api("/reset/confirm","POST",{email,code:$("#aCode").value,password:pw});$("#aForm").reset();setMode("in");$("#aHint").textContent="Password updated. Sign in with your new password."}
    }else{
      let r;
      if(mode==="adminup")r=await api("/admin/register","POST",{name:$("#aName").value,email,phone:$("#aPhone").value,password:pw,code:$("#aAdminCode").value});
      else{
        const body=mode==="up"?{name:$("#aName").value,email,phone:$("#aPhone").value,password:pw}:{email,password:pw};
        if(mode==="admin")body.admin=true;
        r=await api(mode==="up"?"/register":"/login","POST",body);
      }
      $("#aForm").reset();location.hash=r.user.role==="admin"?"admin":"board";await route();
    }
  }catch(x){err.textContent=x.message}
  finally{btn.disabled=false}
};
async function signOut(){try{await api("/logout","POST")}catch(e){}me=null;items=[];location.hash="signedout";route()}
$("#logout").onclick=signOut;$("#admOut").onclick=signOut;
$("#backIn").onclick=()=>{location.hash="signin";route()};

async function route(){
  try{me=(await api("/me")).user}catch(e){me=null}
  let v=(location.hash||"").slice(1);
  if(!me&&v!=="signedout")v="signin";
  if(me){
    v=me.role==="admin"?"admin":"board";   // administrators only see the admin area, students only see the board
    history.replaceState(null,"","#"+v);
  }
  $("#vAuth").hidden=v!=="signin";$("#vOut").hidden=v!=="signedout";$("#vApp").hidden=v!=="board";$("#vAdmin").hidden=v!=="admin";
  document.body.classList.toggle("wine",v==="signin");
  $("#notice").textContent="";$("#admNotice").textContent="";
  if(v==="signin")setMode("in");
  if(v==="board"){$("#hi").textContent="Hi, "+me.name.split(" ")[0];await loadItems()}
  if(v==="admin"){$("#admHi").textContent="Admin: "+me.name;await loadAdmin()}
  window.scrollTo(0,0);
}
window.addEventListener("hashchange",route);

/* ---- items and claims ---- */
async function loadItems(){
  try{const r=await Promise.all([api("/items"),api("/claims")]);items=r[0].items;claims=r[1]}
  catch(e){items=[];claims={mine:[],incoming:[]}}
  render();
}
function fill(sel,list,first){sel.innerHTML=(first?`<option value="">${first}</option>`:"")+list.map(x=>`<option>${x}</option>`).join("")}
fill($("#cat"),CATS);fill($("#loc"),LOCS);fill($("#fcat"),CATS,"All categories");
const words=t=>t.toLowerCase().split(/\W+/).filter(w=>w.length>3);
function ago(d){const n=Math.round((new Date(iso(0))-new Date(d))/864e5);return n<=0?"today":n===1?"yesterday":n+" days ago"}
function matchFor(it){
  if(it.done)return null;const w=words(it.title);
  return items.find(o=>!o.done&&o.type!==it.type&&o.cat===it.cat&&(o.loc===it.loc||words(o.title).some(x=>w.includes(x))))||null;
}
function claimHtml(i,mine){
  if(mine){
    const inc=claims.incoming.filter(c=>c.item_id===i.id);
    if(!inc.length)return "";
    return `<div class="claims"><b>Claims on this item</b>`+inc.map(c=>`<div class="claim"><span><b>${esc(c.claimant_name)}</b>: ${esc(c.message)}</span>
      <span><span class="pill ${c.status}">${STATUS[c.status]}</span></span>
      ${c.status==="pending"?`<span class="acts"><button class="btn ghost" data-act="approve" data-id="${c.id}">Approve</button><button class="btn ghost" data-act="reject" data-id="${c.id}">Reject</button></span>`:""}
      ${c.status==="approved"?`<span class="contact">Contact: ${esc(c.claimant_email||"")} · ${esc(c.claimant_phone||"")}</span>`:""}</div>`).join("")+`</div>`;
  }
  if(i.done)return "";
  const mc=claims.mine.find(c=>c.item_id===i.id);
  if(mc)return `<p class="match">Your claim: <span class="pill ${mc.status}">${STATUS[mc.status]}</span></p>`;
  return `<div class="acts"><button class="btn" data-act="claim" data-id="${i.id}">${i.type==="found"?"This is mine":"I found this"}</button></div>`;
}
function render(){
  if(!me)return;
  const q=$("#q").value.trim().toLowerCase(),c=$("#fcat").value,s=$("#show").value;
  const list=items.filter(i=>(filter==="all"||(filter==="mine"?i.owner===me.id:i.type===filter))&&(!c||i.cat===c)&&(s==="all"||(s==="done")===!!i.done)&&(!q||(i.title+" "+i.desc+" "+i.loc+" "+i.cat).toLowerCase().includes(q)));
  const open=items.filter(i=>!i.done),n=t=>open.filter(i=>i.type===t).length;
  $("#stats").innerHTML=`<div class="stat l"><b>${n("lost")}</b><span>lost items</span></div><div class="stat f"><b>${n("found")}</b><span>found, waiting for owners</span></div><div class="stat"><b>${items.filter(i=>i.done).length}</b><span>returned</span></div>`;
  $("#grid").innerHTML=list.length?list.map(i=>{
    const m=matchFor(i),mine=i.owner===me.id;
    return `<article class="tag ${i.type}${i.done?" done":""}">
      <span class="badge">${i.done?"Returned":i.type==="lost"?"Lost":"Found"}</span>
      <h3>${esc(i.title)}</h3>
      <p class="meta">${esc(i.cat)} · ${esc(i.loc)} · ${ago(i.date)}</p>
      ${i.desc?`<p class="desc">${esc(i.desc)}</p>`:""}
      <p class="contact">Contact: ${esc(i.contact)}</p>
      <p class="by">Posted by ${mine?"you":esc(i.by||"a student")}</p>
      ${m?`<p class="match">Possible match: <button data-match="${esc(m.title)}">${esc(m.title)}</button></p>`:""}
      ${claimHtml(i,mine)}
      ${mine?`<div class="acts">
        ${i.done?`<button class="btn ghost" data-act="reopen" data-id="${i.id}">Reopen</button>`:`<button class="btn ghost" data-act="done" data-id="${i.id}">Mark returned</button>`}
        <button class="btn ghost" data-act="del" data-id="${i.id}">Remove</button></div>`:""}
      </article>`}).join("")
    :`<p class="empty">No items match. Clear the search or post a new item.</p>`;
}
function openForm(type){
  const f=$("#form");f.hidden=false;
  f.querySelector(`input[name=type][value=${type}]`).checked=true;
  $("#formTitle").textContent=type==="lost"?"Report a lost item":"Report a found item";
  $("#date").value=iso(0);$("#date").max=iso(0);$("#contact").value=$("#contact").value||me.email;$("#err").textContent="";
  $("#title").focus();f.scrollIntoView({behavior:"smooth",block:"start"});
}
document.querySelectorAll("[data-new]").forEach(b=>b.onclick=()=>openForm(b.dataset.new));
$("#cancel").onclick=()=>{$("#form").hidden=true;$("#form").reset()};
$("#form").onsubmit=async e=>{
  e.preventDefault();
  try{
    const r=await api("/items","POST",{type:document.querySelector("input[name=type]:checked").value,title:$("#title").value,cat:$("#cat").value,loc:$("#loc").value,date:$("#date").value,contact:$("#contact").value,desc:$("#desc").value});
    $("#form").hidden=true;$("#form").reset();
    $("#notice").textContent=r.matches.length?`Posted. We found ${r.matches.length} possible match${r.matches.length>1?"es":""} and sent an SMS alert to the other owner.`:"Item posted.";
    await loadItems();
  }catch(x){$("#err").textContent=x.message}
};

/* claim dialog */
function openClaim(id){
  const it=items.find(x=>x.id===id);if(!it)return;claimItem=id;
  $("#claimTitle").textContent=it.type==="found"?"Claim “"+it.title+"”":"You found “"+it.title+"”?";
  $("#claimHint").textContent=it.type==="found"?"Say something only the owner would know (a mark, what is inside, a lock-screen picture). The person who posted it will review your message.":"Tell the owner where and when you found it. They will review your message.";
  $("#claimMsg").value="";$("#claimErr").textContent="";$("#claimBox").showModal();$("#claimMsg").focus();
}
$("#claimCancel").onclick=()=>$("#claimBox").close();
$("#claimSend").onclick=async()=>{
  try{
    await api("/items/"+claimItem+"/claims","POST",{message:$("#claimMsg").value});
    $("#claimBox").close();$("#notice").textContent="Claim sent. You will get an SMS when it is decided.";await loadItems();
  }catch(x){$("#claimErr").textContent=x.message}
};

$("#grid").onclick=async e=>{
  const m=e.target.dataset.match;
  if(m){$("#q").value=m;$("#show").value="open";filter="all";syncChips();render();showResults();return}
  const a=e.target.dataset.act;if(!a)return;const id=+e.target.dataset.id;
  if(a==="claim"){openClaim(id);return}
  try{
    if(a==="del"){if(!confirm("Remove this item for good?"))return;await api("/items/"+id,"DELETE")}
    else if(a==="approve"||a==="reject"){
      await api("/claims/"+id,"PATCH",{decision:a==="approve"?"approved":"rejected"});
      await loadItems();
      const c=claims.incoming.find(x=>x.id===id);
      $("#notice").textContent=a==="approve"&&c?`Approved. The item is marked returned. Contact ${c.claimant_name}: ${c.claimant_email} / ${c.claimant_phone}`:"Claim updated.";
      return;
    }
    else await api("/items/"+id,"PATCH",{done:a==="done"});
    await loadItems();
  }catch(x){$("#notice").textContent=x.message}
};
function syncChips(){document.querySelectorAll("#chips .chip").forEach(c=>c.setAttribute("aria-pressed",c.dataset.f===filter))}
function showResults(){$("#q").scrollIntoView({behavior:"smooth",block:"center"})}   // so the list is never hidden below the banner
$("#chips").onclick=e=>{if(e.target.dataset.f){filter=e.target.dataset.f;syncChips();render();showResults()}};
["#q","#fcat","#show"].forEach(s=>$(s).addEventListener("change",showResults));
["#q","#fcat","#show"].forEach(s=>$(s).addEventListener("input",render));

/* ---- campus logo: one logo for everybody, set by the administrator ---- */
function applyLogo(){
  const has=!!(logo&&logo.url);
  $("#wm").style.backgroundImage=has?`url("${logo.url}")`:"none";
  $("#wm").style.opacity=has?logo.opacity/100:0;
  $("#hdrLogo").hidden=!has;if(has)$("#hdrLogo").src=logo.url;$("#hdrTag").hidden=has;
}
async function loadLogo(){try{logo=(await api("/settings")).logo}catch(e){logo=null}applyLogo()}

/* ---- administrator dashboard ---- */
async function loadAdmin(){
  try{
    const r=await Promise.all([api("/admin/claims"),api("/items"),api("/admin/users"),api("/admin/sms")]);
    adm={claims:r[0].claims,items:r[1].items,users:r[2].users,sms:r[3].sms};
  }catch(e){$("#admNotice").textContent=e.message;adm={claims:[],items:[],users:[],sms:[]}}
  renderAdmin();
}
const table=(head,rows)=>rows.length?`<div class="tblw"><table class="tbl"><thead><tr>${head.map(x=>`<th>${x}</th>`).join("")}</tr></thead><tbody>${rows.map(r=>`<tr>${r.map(x=>`<td>${x}</td>`).join("")}</tr>`).join("")}</tbody></table></div>`:`<p class="empty">Nothing here yet.</p>`;
const pill=s=>`<span class="pill ${s}">${STATUS[s]}</span>`;
const day=d=>esc(String(d).slice(0,10));
const claimRows=list=>table(["Item","Claimant","Message","Status","Date",""],list.map(c=>[esc(c.item_title)+` <small>(${c.item_type})</small>`,esc(c.claimant_name),esc(c.message),pill(c.status),day(c.created),
  c.status==="pending"?`<button class="btn ghost" data-a="approve" data-id="${c.id}">Approve</button><button class="btn ghost" data-a="reject" data-id="${c.id}">Reject</button>`:""]));
const itemRows=list=>table(["Item","Type","Category","Posted by","Place","Date","Status",""],list.map(i=>[esc(i.title),i.type,esc(i.cat),esc(i.by),esc(i.loc),day(i.date),i.done?"Returned":"Open",
  (i.done?`<button class="btn ghost" data-a="reopen" data-id="${i.id}">Reopen</button>`:`<button class="btn ghost" data-a="return" data-id="${i.id}">Mark returned</button>`)+`<button class="btn ghost" data-a="delitem" data-id="${i.id}">Remove</button>`]));
function filteredItems(){
  const q=admQ.trim().toLowerCase();
  return adm.items.filter(i=>(admSt==="all"||(admSt==="done")===!!i.done)&&(!q||(i.title+" "+i.by+" "+i.loc+" "+i.cat+" "+i.type).toLowerCase().includes(q)));
}
function renderAdmin(){
  const open=adm.items.filter(i=>!i.done).length,pend=adm.claims.filter(c=>c.status==="pending");
  $("#admStats").innerHTML=`<div class="stat"><b>${adm.users.length}</b><span>users</span></div><div class="stat l"><b>${open}</b><span>open items</span></div><div class="stat f"><b>${adm.items.length-open}</b><span>returned</span></div><div class="stat"><b>${pend.length}</b><span>claims waiting</span></div>`;
  document.querySelectorAll("#admTabs .chip").forEach(c=>c.setAttribute("aria-pressed",c.dataset.t===admTab));
  let h="";
  if(admTab==="overview")h=`<h2 class="adm-h">Claims waiting for a decision</h2>`+claimRows(pend.slice(0,8))+`<h2 class="adm-h">Latest items</h2>`+itemRows(adm.items.slice(0,6));
  if(admTab==="claims")h=claimRows(adm.claims);
  if(admTab==="items")h=`<div class="tools adm-tools"><input id="admQ" type="search" placeholder="Search items, people, places" aria-label="Search items" value="${esc(admQ)}">
    <select id="admSt" aria-label="Status"><option value="all">All items</option><option value="open">Open</option><option value="done">Returned</option></select></div><div id="admTable"></div>`;
  if(admTab==="users")h=table(["Name","Email","Phone","Role","Posts","Joined",""],adm.users.map(u=>[esc(u.name),esc(u.email),esc(u.phone),u.role,u.items,day(u.created),
    u.role==="admin"?"":`<button class="btn ghost" data-a="deluser" data-id="${u.id}">Remove user</button>`]));
  if(admTab==="sms")h=`<p class="note">The last 100 text messages. Reset codes are hidden. “console” means the message was only recorded, not sent to a phone.</p>`+table(["When","To","Message","Status"],adm.sms.map(m=>{
    const k=String(m.status).split(":")[0];return [esc(String(m.created)),esc(m.to_phone),esc(m.message),`<span class="pill ${esc(k)}">${esc(m.status)}</span>`]}));
  if(admTab==="settings")h=`<section class="logobox"><h2>Campus logo</h2>
    <p class="note">One logo for everybody. It shows in the student header and as a faint picture over every page, including the login page. A PNG with a transparent background works best.</p>
    <div class="lgrow">${logo?`<img id="lgPrev" src="${esc(logo.url)}" alt="Current campus logo">`:""}<div>
      <label for="lgFile">Logo image (PNG, JPG or WebP)</label><input id="lgFile" type="file" accept="image/png,image/jpeg,image/webp">
      <label for="lgRange">Visibility <span id="lgOp">${logo?logo.opacity:15}%</span></label><input id="lgRange" type="range" min="3" max="40" value="${logo?logo.opacity:15}">
    </div></div><p class="note" id="lgMsg" role="status"></p>
    ${logo?`<button class="btn ghost" id="lgDel" type="button">Remove logo</button>`:""}</section>`;
  $("#admBody").innerHTML=h;
  if(admTab==="items"){$("#admSt").value=admSt;$("#admTable").innerHTML=itemRows(filteredItems())}
}
$("#admTabs").onclick=e=>{if(e.target.dataset.t){admTab=e.target.dataset.t;$("#admNotice").textContent="";renderAdmin()}};
$("#admBody").addEventListener("input",e=>{
  if(e.target.id==="admQ"||e.target.id==="admSt"){admQ=$("#admQ").value;admSt=$("#admSt").value;$("#admTable").innerHTML=itemRows(filteredItems())}
  if(e.target.id==="lgRange"){$("#lgOp").textContent=e.target.value+"%";if(logo)$("#wm").style.opacity=e.target.value/100}
});
$("#admBody").addEventListener("change",async e=>{
  const m=$("#lgMsg");
  try{
    if(e.target.id==="lgRange"&&logo){logo=(await api("/admin/logo","PATCH",{opacity:+e.target.value})).logo;applyLogo();m.textContent="Saved."}
    if(e.target.id==="lgFile"){
      const f=e.target.files[0];if(!f)return;m.textContent="";
      if(!/^image\/(png|jpeg|webp)$/.test(f.type)){m.textContent="Choose a PNG, JPG or WebP image.";return}
      if(f.size>5e6){m.textContent="Use an image under 5 MB.";return}
      const url=await new Promise((ok,no)=>{const r=new FileReader();r.onload=()=>ok(r.result);r.onerror=no;r.readAsDataURL(f)});
      const img=await new Promise((ok,no)=>{const i=new Image();i.onload=()=>ok(i);i.onerror=no;i.src=url});
      const w=img.naturalWidth||600,h=img.naturalHeight||600,s=Math.min(1,600/Math.max(w,h)),c=document.createElement("canvas");
      c.width=Math.round(w*s);c.height=Math.round(h*s);c.getContext("2d").drawImage(img,0,0,c.width,c.height);
      logo=(await api("/admin/logo","POST",{image:c.toDataURL("image/png"),opacity:+$("#lgRange").value})).logo;applyLogo();renderAdmin();$("#lgMsg").textContent="Logo saved for everyone.";
    }
  }catch(x){m.textContent=x.message||"Could not use that image."}
});
$("#admBody").onclick=async e=>{
  if(e.target.id==="lgDel"){try{await api("/admin/logo","DELETE");logo=null;applyLogo();renderAdmin();$("#lgMsg").textContent="Logo removed."}catch(x){$("#lgMsg").textContent=x.message}return}
  const a=e.target.dataset.a;if(!a)return;const id=+e.target.dataset.id;
  try{
    if(a==="approve"||a==="reject")await api("/claims/"+id,"PATCH",{decision:a==="approve"?"approved":"rejected"});
    else if(a==="return"||a==="reopen")await api("/items/"+id,"PATCH",{done:a==="return"});
    else if(a==="delitem"){if(!confirm("Remove this item for good?"))return;await api("/items/"+id,"DELETE")}
    else if(a==="deluser"){if(!confirm("Remove this user and all their posts and claims?"))return;await api("/admin/users/"+id,"DELETE")}
    $("#admNotice").textContent="Done.";await loadAdmin();
  }catch(x){$("#admNotice").textContent=x.message}
};

loadLogo();
route();
