(function(){'use strict';
const uk=window.UAFFront&&UAFFront.language==='uk',t=(en,ua)=>uk?ua:en;
function parseMath(source){
 const tokens=String(source||'').match(/\s*(?:\d+(?:\.\d+)?|[()+\-*/])\s*/g)||[];
 const compact=tokens.join('').replace(/\s/g,'');
 if(compact!==String(source||'').replace(/\s/g,''))throw new Error('Invalid formula');
 let i=0;
 function atom(){let t=tokens[i++];if(!t)throw new Error('Unexpected end');t=t.trim();if(t==='('){let v=expr();if((tokens[i++]||'').trim()!==')')throw new Error('Missing )');return v;}if(t==='-')return -atom();if(t==='+')return atom();if(/^\d/.test(t))return Number(t);throw new Error('Invalid value');}
 function term(){let v=atom();while(i<tokens.length&&['*','/'].includes(tokens[i].trim())){let op=tokens[i++].trim(),n=atom();v=op==='*'?v*n:v/n;}return v;}
 function expr(){let v=term();while(i<tokens.length&&['+','-'].includes(tokens[i].trim())){let op=tokens[i++].trim(),n=term();v=op==='+'?v+n:v-n;}return v;}
 const result=expr();if(i!==tokens.length||!Number.isFinite(result))throw new Error('Invalid result');return result;
}
function validateCheckboxGroups(root){
 const editors=root.querySelectorAll('[data-uaf-editor-required="1"]');
 for(const wrapper of editors){const textarea=wrapper.querySelector('textarea');if(!textarea)continue;const editor=window.tinyMCE&&window.tinyMCE.get(textarea.id);const value=editor?editor.getContent({format:'text'}).trim():textarea.value.trim();textarea.setCustomValidity(value?'':t('This field is required.','Це поле обов’язкове.'));if(!value){textarea.reportValidity();return false;}}
 const groups=root.querySelectorAll('[data-uaf-required]');
 for(const group of groups){
  const inputs=group.querySelectorAll('input[type=checkbox]');
  const first=inputs[0];if(!first)continue;
  const valid=Array.from(inputs).some(input=>input.checked);
  first.setCustomValidity(valid?'':t('Choose at least one option.','Оберіть хоча б один варіант.'));
  if(!valid){first.reportValidity();return false;}
 }
 return true;
}
function setupImagePreviews(form){
 const urls=[];
 form.querySelectorAll('input[type=file][data-uaf-image]').forEach(input=>{
  input.addEventListener('change',()=>{
   const box=input.closest('.uaf-item')?.querySelector('.uaf-image-preview');if(!box)return;
   box.innerHTML='';
   const file=input.files&&input.files[0];if(!file||!file.type.startsWith('image/'))return;
   const image=document.createElement('img');image.alt=t('Selected image preview','Попередній перегляд зображення');image.src=URL.createObjectURL(file);urls.push(image.src);box.appendChild(image);
  });
 });
 form.addEventListener('reset',()=>setTimeout(()=>{form.querySelectorAll('.uaf-image-preview').forEach(box=>box.innerHTML='');urls.forEach(url=>URL.revokeObjectURL(url));},0));
}
function updateMessenger(input){
 const link=input.closest('.uaf-item')?.querySelector('[data-uaf-messenger]');if(!link)return;
 const type=link.dataset.uafMessenger||link.getAttribute('data-uaf-messenger');
 const value=input.value.trim();
 if(!value){link.href='#';link.setAttribute('aria-disabled','true');return;}
 link.removeAttribute('aria-disabled');
 if(type==='viber'){
  const number=value.replace(/[^\\d+]/g,'');
  link.href='viber://chat?number='+encodeURIComponent(number);
 }else{
  const username=value.replace(/^@/,'');
  link.href='https://t.me/'+encodeURIComponent(username);
 }
}
function setupMessengerLinks(form){
 form.querySelectorAll('[data-uaf-messenger]').forEach(link=>{
  const input=link.closest('.uaf-item')?.querySelector('input');if(!input)return;
  updateMessenger(input);
  input.addEventListener('input',()=>updateMessenger(input));
  link.addEventListener('click',e=>{if(link.getAttribute('aria-disabled')==='true'||link.getAttribute('href')==='#')e.preventDefault();});
 });
 form.addEventListener('reset',()=>setTimeout(()=>form.querySelectorAll('[data-uaf-messenger]').forEach(link=>{const input=link.closest('.uaf-item')?.querySelector('input');if(input)updateMessenger(input);}),0));
}
function setupWizard(form){
 const grid=form.querySelector('.uaf-form-grid');if(!grid||!grid.querySelector('[data-page-break]'))return;
 const pages=[document.createElement('div')];pages[0].className='uaf-form-page';
 Array.from(grid.children).forEach(node=>{if(node.matches('[data-page-break]')){const page=document.createElement('div');page.className='uaf-form-page';pages.push(page);}else pages[pages.length-1].appendChild(node);});
 if(pages.length>1&&!pages[pages.length-1].children.length)pages.pop();
 grid.replaceChildren(...pages);
 const nav=document.createElement('div');nav.className='uaf-page-nav';nav.innerHTML='<div class="uaf-progress"><span class="uaf-progress-bar"></span></div><button type="button" class="uaf-prev">'+t('Back','Назад')+'</button><span class="uaf-page-count"></span><button type="button" class="uaf-next">'+t('Next','Далі')+'</button>';grid.after(nav);
 let current=0;const prev=nav.querySelector('.uaf-prev'),next=nav.querySelector('.uaf-next'),count=nav.querySelector('.uaf-page-count'),bar=nav.querySelector('.uaf-progress-bar'),submit=form.querySelector('.uaf-submit'),captcha=form.querySelector('.uaf-captcha');
 function show(){pages.forEach((page,index)=>{page.hidden=index!==current;page.querySelectorAll('input,select,textarea,button').forEach(el=>{el.disabled=index!==current;});});prev.hidden=current===0;next.hidden=current===pages.length-1;if(submit)submit.hidden=current!==pages.length-1;if(captcha)captcha.hidden=current!==pages.length-1;count.textContent=t('Step ','Крок ')+(current+1)+t(' of ',' з ')+pages.length;bar.style.width=((current+1)/pages.length*100)+'%';}
 function valid(){
  if(window.tinyMCE&&typeof window.tinyMCE.triggerSave==='function')window.tinyMCE.triggerSave();
  if(!validateCheckboxGroups(pages[current]))return false;
  const requiredEditors=pages[current].querySelectorAll('[data-uaf-editor-required="1"]');
  for(const wrapper of requiredEditors){
   const textarea=wrapper.querySelector('textarea');
   const value=textarea?String(textarea.value||''):'';
   const plain=value.replace(/<[^>]*>/g,'').replace(/&nbsp;|&#160;|\\s/g,'').trim();
   if(!plain){
    if(textarea){textarea.setAttribute('aria-invalid','true');if(window.tinyMCE&&window.tinyMCE.get(textarea.id))window.tinyMCE.get(textarea.id).focus();else textarea.focus();}
    return false;
   }
   if(textarea)textarea.removeAttribute('aria-invalid');
  }
  const controls=pages[current].querySelectorAll('input,select,textarea');
  for(const el of controls){if(!el.disabled&&!el.checkValidity()){el.reportValidity();return false;}}
  return true;
 }
 prev.addEventListener('click',()=>{if(current>0){current--;show();}});
 next.addEventListener('click',()=>{if(valid()&&current<pages.length-1){current++;show();}});
 form.addEventListener('uaf:prepare',()=>pages.forEach(page=>page.querySelectorAll('input,select,textarea').forEach(el=>el.disabled=false)));
 form.addEventListener('reset',()=>setTimeout(()=>{current=0;show();},0));
 show();
}
function setupCalculator(form){
 form.addEventListener('input',function(){
  form.querySelectorAll('[data-uaf-calculator]').forEach(output=>{
   const formula=output.getAttribute('data-uaf-calculator')||'';
   const expr=formula.replace(/\{([a-zA-Z0-9_-]+)\}/g,(_,key)=>{const field=form.querySelector('[name="uaf_fields['+CSS.escape(key)+']"]');return field?String(Number(field.value)||0):'0';});
   try{const value=parseMath(expr);output.value=String(Math.min(Number(output.max||Infinity),Math.max(Number(output.min||-Infinity),value)));}catch(e){output.value='';}
  });
 });
}
document.addEventListener('DOMContentLoaded',()=>document.querySelectorAll('.uaf-form').forEach(form=>{setupWizard(form);setupCalculator(form);setupImagePreviews(form);setupMessengerLinks(form);form.querySelectorAll('[data-uaf-phone]').forEach(input=>{if(input.value)applyPhoneMask(input);});}));
document.addEventListener('submit',function(e){
 const f=e.target.closest('.uaf-form');if(!f)return;e.preventDefault();
 if(!validateCheckboxGroups(f))return;
 f.dispatchEvent(new Event('uaf:prepare'));
 if(window.tinyMCE&&typeof tinyMCE.triggerSave==='function')tinyMCE.triggerSave();
 const b=f.querySelector('.uaf-submit'),m=f.querySelector('.uaf-feedback');b.disabled=true;m.textContent=t('Sending…','Надсилання…');const d=new FormData(f);d.append('action','uaf_submit');
 fetch(UAFFront.ajax,{method:'POST',credentials:'same-origin',body:d}).then(r=>r.json()).then(r=>{m.textContent=r.success?(r.data.message||t('Sent','Надіслано')):(r.data&&r.data.message||t('Could not send','Не вдалося надіслати'));if(r.success)f.reset()}).catch(()=>m.textContent=t('Connection error','Помилка з’єднання')).finally(()=>b.disabled=false);
});
function applyPhoneMask(input, requestedCaret){
 const mask=input.getAttribute('data-uaf-phone-mask')||'+38 (099) 999-99-99';
 const source=String(input.value||'');
 if(!source)return;
 const caret=Number.isInteger(requestedCaret)?requestedCaret:(input.selectionStart===null?source.length:input.selectionStart);
 const beforeDigits=(source.slice(0,caret).match(/\d/g)||[]).length;
 const first=mask.indexOf('9');
 const beforeMask=first>0?mask.slice(0,first):'';
 const fixedPrefix=(beforeMask.match(/\d/g)||[]).join('');
 const open=beforeMask.indexOf('(');
 const countryPrefix=(open>=0?beforeMask.slice(0,open):beforeMask).replace(/\D/g,'');
 const localPrefix=open>=0?(beforeMask.slice(open+1).match(/\d/g)||[]).join(''):'';
 let digits=(source.match(/\d/g)||[]).join('');
 let removed=0;
 if(fixedPrefix&&digits.startsWith(fixedPrefix))removed=fixedPrefix.length;
 else if(countryPrefix&&digits.startsWith(countryPrefix))removed=countryPrefix.length;
 else if(localPrefix&&digits.startsWith(localPrefix))removed=localPrefix.length;
 digits=digits.slice(removed).slice(0,(mask.match(/9/g)||[]).length);
 const target=Math.max(0,beforeDigits-removed);
 let out='',index=0,position=0;
 for(let i=0;i<mask.length;i++){
  if(mask[i]==='9'){
   if(index>=digits.length)break;
   out+=digits[index++];
   if(index<=target)position=out.length;
  }else if(index<digits.length||i===0||i<first){
   out+=mask[i];
   if(index<=target)position=out.length;
  }
 }
 input.value=out;
 const next=Math.min(out.length,position||out.length);
 try{input.setSelectionRange(next,next);}catch(error){}
}
document.addEventListener('input',function(e){if(e.target.matches('[data-uaf-phone]'))applyPhoneMask(e.target);});
document.addEventListener('keydown',function(e){
 const input=e.target;
 if(!input.matches||!input.matches('[data-uaf-phone]'))return;
 const start=input.selectionStart,end=input.selectionEnd,value=input.value;
 if(start!==end)return;
 const mask=input.getAttribute('data-uaf-phone-mask')||'+38 (099) 999-99-99';
 const first=mask.indexOf('9');
 if(e.key==='Backspace'&&start>0&&!/\d/.test(value[start-1])){
  let index=start-1;while(index>=first&&!/\d/.test(value[index]))index--;
  if(index>=first){e.preventDefault();input.value=value.slice(0,index)+value.slice(index+1);applyPhoneMask(input,index);}
 }else if(e.key==='Delete'&&start<value.length&&!/\d/.test(value[start])){
  let index=start+1;while(index<value.length&&!/\d/.test(value[index]))index++;
  if(index<value.length){e.preventDefault();input.value=value.slice(0,index)+value.slice(index+1);applyPhoneMask(input,start);}
 }
});
document.addEventListener('click',function(e){const a=e.target.closest('[data-contact]');if(!a)return;e.preventDefault();const box=a.closest('.uaf-item'),input=box&&box.querySelector('input');if(!input||!input.value)return;const num=input.value.replace(/[^\d+]/g,'');a.href=a.dataset.contact==='viber'?'viber://chat?number='+encodeURIComponent(num):'https://t.me/'+encodeURIComponent(num.replace(/^\+/,''));window.open(a.href,'_blank','noopener');});
})();