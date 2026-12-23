const CONTACT_EMAIL = "allen@oviatech.com";

export function enquiryErrorMessage() {
  return `Something went wrong. Please email us directly at ${CONTACT_EMAIL} or call +1 782 446 5923.`;
}

export function trackGenerateLead(method) {
  if (typeof window.gtag !== "function") return;
  window.gtag("event", "generate_lead", {
    method: method || "website",
  });
}

export async function submitEnquiry(endpoint, payload) {
  const res = await fetch(endpoint, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(payload),
  });

  let body = {};
  try {
    body = await res.json();
  } catch {
    body = {};
  }

  return res.ok && body && body.ok === true;
}
