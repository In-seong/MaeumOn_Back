import{d as A,L as M,u as P,r as f,y as I,A as S,b4 as H,b7 as R,c as r,o as i,e as t,g as d,i as T,t as a,n as k,k as m,F as u,x as b}from"./agent-xyeeEAvF.js";const V={class:"min-h-screen bg-[#F5F5F5]"},U={class:"bg-white border-b border-[#E8E8E8] px-4 py-3 flex items-center gap-3"},O={key:0,class:"text-center py-10"},G={key:1,class:"p-4 space-y-4 pb-20"},K={class:"bg-white rounded-[14px] border border-[#E8E8E8] p-4"},Y={class:"space-y-2 text-[14px]"},q={class:"flex justify-between"},J={class:"text-[#333] font-medium"},Q={class:"flex justify-between"},W={class:"text-[#333]"},X={class:"flex justify-between"},Z={class:"text-[#333]"},tt={key:0,class:"flex justify-between"},et={class:"text-[#333]"},st={class:"bg-white rounded-[14px] border border-[#E8E8E8] p-4"},ot={class:"flex justify-between items-center mb-3"},nt={class:"space-y-2 text-[14px]"},at={class:"flex justify-between"},rt={class:"text-[#333]"},it={key:0,class:"flex justify-between"},lt={class:"text-[#333]"},dt={class:"flex justify-between"},ct={class:"font-bold text-[#FF6B2D]"},ut={key:0,class:"bg-white rounded-[14px] border border-[#E8E8E8] p-4"},pt={class:"flex items-center justify-between mb-3"},xt={key:0,class:"flex gap-2"},mt={class:"space-y-3"},bt={key:0},ht=["src"],_t={key:1},ft=["src"],vt={key:1,class:"bg-white rounded-[14px] border border-[#E8E8E8] overflow-hidden"},gt={class:"px-4 py-3 border-b border-[#E8E8E8]"},yt={class:"text-[14px] font-bold text-[#333]"},wt={class:"divide-y divide-[#F0F0F0]"},kt={class:"flex justify-between items-start mb-1"},Et={class:"text-[14px] font-medium text-[#333]"},Ft={class:"flex justify-between text-[13px]"},$t={class:"text-[#999]"},zt={class:"font-medium text-[#FF6B2D]"},Bt={key:0,class:"text-[12px] text-[#BBB] mt-0.5 truncate"},Dt={key:0,class:"bg-white rounded-[14px] border border-[#E8E8E8] overflow-hidden"},jt={class:"divide-y divide-[#F0F0F0]"},Ct={class:"flex justify-between items-start"},Nt={class:"text-[14px] font-medium text-[#333]"},Lt={class:"text-[14px] font-medium text-[#333]"},At={class:"text-[12px] text-[#999] mt-0.5"},Mt={key:1,class:"bg-white rounded-[14px] border border-[#E8E8E8] overflow-hidden"},Pt={class:"divide-y divide-[#F0F0F0]"},It={class:"flex justify-between items-start"},St={class:"text-[14px] font-medium text-[#333]"},Ht={class:"text-[14px] font-medium text-[#333]"},Rt={class:"text-[12px] text-[#999] mt-0.5"},Ut=A({__name:"UnclaimedDetailView",setup(Tt){const E=M(),F=P(),v=Number(E.params.sessionId),o=f(null),p=f([]),g=f(!0),$=I(()=>{if(!o.value)return[];const s=o.value.nts_insurance_data;return!s||!Array.isArray(s)?[]:s});function z(s){return{consent:"동의서",identity_verify:"본인인증",id_upload:"신분증",signature:"서명",fetching:"조회중",analyzing:"분석중",completed:"완료",cancelled:"취소"}[s]??s}function B(s){const e="text-[12px] font-medium px-2.5 py-1 rounded-full";return s==="completed"?`${e} bg-green-50 text-green-600`:s==="cancelled"?`${e} bg-gray-100 text-gray-500`:`${e} bg-[#FFF3ED] text-[#FF6B2D]`}function D(s){return{unclaimed:"미청구",claiming:"청구중",claimed:"청구완료",not_applicable:"해당없음"}[s]??s}function j(s){const e="text-[11px] font-medium px-2 py-0.5 rounded-full";return s==="claimed"?`${e} bg-green-50 text-green-600`:s==="claiming"?`${e} bg-blue-50 text-blue-600`:s==="not_applicable"?`${e} bg-gray-100 text-gray-500`:`${e} bg-[#FFF3ED] text-[#FF6B2D]`}function y(s){return s.replace("T"," ").slice(0,16)}function h(s){const e=s.replace(/\D/g,"");return e.length===11?`${e.slice(0,3)}-****-${e.slice(7)}`:s}function x(s){return s?s.toLocaleString("ko-KR")+"원":"0원"}function C(s){s&&window.open(s,"_blank")}function w(s,e){const n=window.open("","_blank");n&&(n.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>${s}</title>
<style>
  @page { size: A4; margin: 20mm; }
  body { font-family: 'Malgun Gothic', '맑은 고딕', sans-serif; font-size: 14px; line-height: 1.8; color: #111; padding: 20px; }
  h1 { font-size: 22px; text-align: center; margin-bottom: 4px; }
  .subtitle { text-align: center; font-size: 12px; color: #666; margin-bottom: 30px; }
  table.info { width: 100%; border-collapse: collapse; margin: 16px 0; }
  table.info th, table.info td { border: 1px solid #333; padding: 8px 12px; font-size: 13px; }
  table.info th { background: #f5f5f5; width: 120px; text-align: left; font-weight: 600; }
  .legal { font-size: 12px; color: #444; margin-top: 24px; line-height: 1.6; }
  .sig-area { margin-top: 40px; text-align: center; }
  .sig-area .date { font-size: 14px; margin-bottom: 20px; }
  .sig-area .label { font-size: 14px; margin-bottom: 8px; }
  .sig-area img { max-width: 200px; height: auto; }
  .footer { margin-top: 40px; font-size: 11px; color: #999; text-align: center; }
  @media print { body { padding: 0; } }
</style></head><body>${e}
<div class="footer">본 서류는 보험ON 시스템에서 전자적으로 생성되었습니다.</div>
</body></html>`),n.document.close(),setTimeout(()=>n.print(),500))}function N(){const s=o.value;if(!s)return;const e=s.created_at?s.created_at.slice(0,10).replace(/-/g,"."):"",n=s.customer_birth_date??"",c=s.customer_phone?h(s.customer_phone):"",l=`
    <h1>진료기록 열람 및 사본발급 위임장</h1>
    <p class="subtitle">(의료법 시행규칙 별지 제9호의3서식)</p>
    <p>본인은 아래 대리인에게 본인의 진료기록 열람 및 사본 발급을 위임합니다.</p>
    <h3 style="margin-top:24px; font-size:15px;">환자(위임인) 정보</h3>
    <table class="info">
      <tr><th>성명</th><td>${s.customer_name}</td></tr>
      <tr><th>생년월일</th><td>${n}</td></tr>
      <tr><th>연락처</th><td>${c}</td></tr>
      <tr><th>주소</th><td>${s.customer_address??""} ${s.customer_detailed_address??""}</td></tr>
    </table>
    <h3 style="margin-top:24px; font-size:15px;">대리인(수임인) 정보</h3>
    <table class="info">
      <tr><th>소속</th><td>(주)케어온 / 보험ON</td></tr>
      <tr><th>담당 설계사</th><td>-</td></tr>
      <tr><th>환자와의 관계</th><td>보험 설계사 (보험금 청구 대행)</td></tr>
    </table>
    <h3 style="margin-top:24px; font-size:15px;">위임 범위</h3>
    <table class="info">
      <tr><th>요청 서류</th><td>진료기록부, 진료비 계산서·영수증, 진료비 세부산정내역, 처방전, 진단서 등 보험금 청구에 필요한 일체의 의료기록</td></tr>
      <tr><th>사용 목적</th><td>보험금 청구</td></tr>
      <tr><th>유효기간</th><td>작성일로부터 90일</td></tr>
    </table>
    <p class="legal">「의료법」 제21조 및 같은 법 시행규칙 제13조의3에 따라 위 대리인에게 본인의 진료기록 열람 및 사본 발급 권한을 위임합니다.</p>
    <div class="sig-area">
      <p class="date">${e}</p>
      <p class="label">위임인(환자): ${s.customer_name} (서명)</p>
      ${s.signature_url?`<img src="${s.signature_url}" alt="서명" />`:'<p style="color:#999">(서명 없음)</p>'}
    </div>`;w("위임장 - "+s.customer_name,l)}function L(){const s=o.value;if(!s)return;const e=s.created_at?s.created_at.slice(0,10).replace(/-/g,"."):"",n=s.customer_birth_date??"",c=s.customer_phone?h(s.customer_phone):"",l=`
    <h1>진료기록 열람 및 사본 발급 동의서</h1>
    <p class="subtitle">(의료법 시행규칙 별지 제9호의2서식)</p>
    <p>본인은 아래의 진료기록에 대하여 열람 또는 사본 발급에 동의합니다.</p>
    <h3 style="margin-top:24px; font-size:15px;">환자 정보</h3>
    <table class="info">
      <tr><th>성명</th><td>${s.customer_name}</td></tr>
      <tr><th>생년월일</th><td>${n}</td></tr>
      <tr><th>연락처</th><td>${c}</td></tr>
      <tr><th>주소</th><td>${s.customer_address??""} ${s.customer_detailed_address??""}</td></tr>
    </table>
    <h3 style="margin-top:24px; font-size:15px;">요청 내용</h3>
    <table class="info">
      <tr><th>요청 서류</th><td>진료기록부, 진료비 계산서·영수증, 진료비 세부산정내역, 처방전, 진단서 등 제증명 서류</td></tr>
      <tr><th>사용 목적</th><td>보험금 청구</td></tr>
    </table>
    <p class="legal">
      「의료법」 제21조 및 같은 법 시행규칙 제13조의3에 따라 위 진료기록의 열람 또는 사본 발급에 동의합니다.<br>
      ※ 본 동의서는 전자적 방법으로 작성되었으며, 자필 서명과 동등한 효력을 가집니다.
    </p>
    <div class="sig-area">
      <p class="date">${e}</p>
      <p class="label">환자: ${s.customer_name} (서명)</p>
      ${s.signature_url?`<img src="${s.signature_url}" alt="서명" />`:'<p style="color:#999">(서명 없음)</p>'}
    </div>`;w("동의서 - "+s.customer_name,l)}return S(async()=>{try{const[s,e]=await Promise.all([H(v),R(v)]);o.value=s.data.data,p.value=e.data.data}catch{o.value=null}finally{g.value=!1}}),(s,e)=>(i(),r("div",V,[t("div",U,[t("button",{class:"p-1",onClick:e[0]||(e[0]=n=>T(F).back())},[...e[2]||(e[2]=[t("svg",{class:"w-5 h-5 text-[#333]",fill:"none",stroke:"currentColor",viewBox:"0 0 24 24"},[t("path",{"stroke-linecap":"round","stroke-linejoin":"round","stroke-width":"2",d:"M15 19l-7-7 7-7"})],-1)])]),e[3]||(e[3]=t("h1",{class:"text-[17px] font-bold text-[#333]"},"숨은 보험금 상세",-1))]),g.value?(i(),r("div",O,[...e[4]||(e[4]=[t("div",{class:"animate-spin rounded-full h-8 w-8 border-b-2 border-[#FF6B2D] mx-auto"},null,-1)])])):o.value?(i(),r("div",G,[t("div",K,[e[9]||(e[9]=t("h2",{class:"text-[14px] font-bold text-[#333] mb-3"},"고객 정보",-1)),t("dl",Y,[t("div",q,[e[5]||(e[5]=t("dt",{class:"text-[#999]"},"이름",-1)),t("dd",J,a(o.value.customer_name),1)]),t("div",Q,[e[6]||(e[6]=t("dt",{class:"text-[#999]"},"전화번호",-1)),t("dd",W,a(h(o.value.customer_phone)),1)]),t("div",X,[e[7]||(e[7]=t("dt",{class:"text-[#999]"},"생년월일",-1)),t("dd",Z,a(o.value.customer_birth_date),1)]),o.value.customer_address?(i(),r("div",tt,[e[8]||(e[8]=t("dt",{class:"text-[#999]"},"주소",-1)),t("dd",et,a(o.value.customer_address),1)])):d("",!0)])]),t("div",st,[t("div",ot,[e[10]||(e[10]=t("h2",{class:"text-[14px] font-bold text-[#333]"},"조회 정보",-1)),t("span",{class:k(B(o.value.status))},a(z(o.value.status)),3)]),t("dl",nt,[t("div",at,[e[11]||(e[11]=t("dt",{class:"text-[#999]"},"조회일",-1)),t("dd",rt,a(y(o.value.created_at)),1)]),o.value.analyzed_at?(i(),r("div",it,[e[12]||(e[12]=t("dt",{class:"text-[#999]"},"분석완료",-1)),t("dd",lt,a(y(o.value.analyzed_at)),1)])):d("",!0),t("div",dt,[e[13]||(e[13]=t("dt",{class:"text-[#999]"},"총 미청구 예상액",-1)),t("dd",ct,a(x(Number(o.value.total_unclaimed_amount??0))),1)])])]),o.value.id_card_url||o.value.signature_url?(i(),r("div",ut,[t("div",pt,[e[16]||(e[16]=t("h2",{class:"text-[14px] font-bold text-[#333]"},"제출 서류",-1)),o.value.signature_url&&o.value.status==="completed"?(i(),r("div",xt,[t("button",{class:"px-3 py-1.5 bg-[#FF6B2D] text-white text-[12px] font-medium rounded-[8px] active:scale-[0.97] transition-all flex items-center gap-1",onClick:N},[...e[14]||(e[14]=[t("svg",{class:"w-3.5 h-3.5",fill:"none",stroke:"currentColor",viewBox:"0 0 24 24"},[t("path",{"stroke-linecap":"round","stroke-linejoin":"round","stroke-width":"2",d:"M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"})],-1),m(" 위임장 ",-1)])]),t("button",{class:"px-3 py-1.5 border border-[#E0E0E0] text-[#666] text-[12px] font-medium rounded-[8px] active:scale-[0.97] transition-all flex items-center gap-1",onClick:L},[...e[15]||(e[15]=[t("svg",{class:"w-3.5 h-3.5",fill:"none",stroke:"currentColor",viewBox:"0 0 24 24"},[t("path",{"stroke-linecap":"round","stroke-linejoin":"round","stroke-width":"2",d:"M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"})],-1),m(" 동의서 ",-1)])])])):d("",!0)]),t("div",mt,[o.value.id_card_url?(i(),r("div",bt,[e[17]||(e[17]=t("p",{class:"text-[12px] text-[#999] mb-1.5"},"주민등록증",-1)),t("img",{src:o.value.id_card_url,alt:"주민등록증",class:"w-full max-w-[300px] rounded-lg border border-[#E8E8E8]",onClick:e[1]||(e[1]=n=>C(o.value.id_card_url))},null,8,ht)])):d("",!0),o.value.signature_url?(i(),r("div",_t,[e[18]||(e[18]=t("p",{class:"text-[12px] text-[#999] mb-1.5"},"서명",-1)),t("img",{src:o.value.signature_url,alt:"서명",class:"max-w-[200px] rounded-lg border border-[#E8E8E8] bg-white p-2"},null,8,ft)])):d("",!0)])])):d("",!0),p.value.length>0?(i(),r("div",vt,[t("div",gt,[t("h2",yt,"분석 결과 ("+a(p.value.length)+"건)",1)]),t("div",wt,[(i(!0),r(u,null,b(p.value,n=>(i(),r("div",{key:n.result_id,class:"px-4 py-3"},[t("div",kt,[t("span",Et,a(n.hospital_name??"-"),1),t("span",{class:k(j(n.claim_status))},a(D(n.claim_status)),3)]),t("div",Ft,[t("span",$t,a(n.visit_date??"-")+" / "+a(n.treatment_type??"-"),1),t("span",zt,a(x(Number(n.estimated_claim_amount??0))),1)]),n.diagnosis?(i(),r("div",Bt,a(n.diagnosis),1)):d("",!0)]))),128))])])):d("",!0),(i(!0),r(u,null,b($.value,(n,c)=>(i(),r(u,{key:c},[n.resDeductibleItem==="2"&&n.resBasicList?.length?(i(),r("div",Dt,[e[19]||(e[19]=t("div",{class:"px-4 py-3 border-b border-[#E8E8E8] bg-blue-50/50"},[t("h2",{class:"text-[14px] font-bold text-[#333]"},[t("svg",{class:"w-4 h-4 inline-block mr-1 text-blue-500",fill:"none",stroke:"currentColor",viewBox:"0 0 24 24"},[t("path",{"stroke-linecap":"round","stroke-linejoin":"round","stroke-width":"2",d:"M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"})]),m(" 국세청 보험료 공제자료 ")])],-1)),t("div",jt,[(i(!0),r(u,null,b(n.resBasicList,(l,_)=>(i(),r("div",{key:_,class:"px-4 py-3"},[t("div",Ct,[t("span",Nt,a(l.resCompanyNm??"-"),1),t("span",Lt,a(x(Number(String(l.resAmountPayment??"0").replace(/,/g,"")))),1)]),t("div",At,a(l.resInsureType??"-")+" / "+a(l.resInsuredPerson??"-"),1)]))),128))])])):d("",!0),n.resDeductibleItem==="3"&&n.resBasicList?.length?(i(),r("div",Mt,[e[20]||(e[20]=t("div",{class:"px-4 py-3 border-b border-[#E8E8E8] bg-green-50/50"},[t("h2",{class:"text-[14px] font-bold text-[#333]"},[t("svg",{class:"w-4 h-4 inline-block mr-1 text-green-500",fill:"none",stroke:"currentColor",viewBox:"0 0 24 24"},[t("path",{"stroke-linecap":"round","stroke-linejoin":"round","stroke-width":"2",d:"M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"})]),m(" 국세청 의료비 공제자료 ")])],-1)),t("div",Pt,[(i(!0),r(u,null,b(n.resBasicList,(l,_)=>(i(),r("div",{key:_,class:"px-4 py-3"},[t("div",It,[t("span",St,a(l.resCompanyNm??"-"),1),t("span",Ht,a(x(Number(String(l.resAmount??"0").replace(/,/g,"")))),1)]),t("div",Rt,a(l.resType??"-")+" / "+a(l.resUserNm??"-"),1)]))),128))])])):d("",!0)],64))),128))])):d("",!0)]))}});export{Ut as default};
