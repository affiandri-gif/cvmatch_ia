import os, json, base64, io, re, math
from functools import lru_cache
from typing import Optional

import httpx, uvicorn
from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel
from sentence_transformers import SentenceTransformer
from sklearn.metrics.pairwise import cosine_similarity

# ── Extraction CV ──────────────────────────────────────────────
try:
    from pypdf import PdfReader
except ImportError:
    PdfReader = None

try:
    import docx as python_docx
except ImportError:
    python_docx = None

# CONFIG

DEEPSEEK_KEY   = os.getenv("DEEPSEEK_API_KEY", "sk-90c047b602f242159348aa460739d44b")
DEEPSEEK_URL   = "https://api.deepseek.com/chat/completions"
DEEPSEEK_MODEL = "deepseek-chat"

# Poids du scoring composite
POIDS = {
    "semantique":   0.40,
    "competences":  0.30,
    "experience":   0.20,
    "localisation": 0.10,
}

# Mots-clés d'expérience senior/junior
SENIOR_MOTS = ["senior", "confirmé", "expert", "lead", "+5", "5 ans", "6 ans", "7 ans", "8 ans", "10 ans"]
JUNIOR_MOTS = ["junior", "débutant", "stage", "0 an", "1 an", "moins d'1"]


app = FastAPI(
    title="CVMatch IA — Agent Expert v4.0",
    description="Scoring intelligent multicritères + comparaison détaillée DeepSeek",
    version="4.0.0"
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_methods=["*"],
    allow_headers=["*"],
)

@lru_cache(maxsize=1)
def get_model() -> SentenceTransformer:
    print("Chargement sentence-transformers all-MiniLM-L6-v2...")
    return SentenceTransformer("all-MiniLM-L6-v2")

# SCHÉMAS
class CVItem(BaseModel):
    id:           str
    nom:          str
    texte:        Optional[str] = ""
    ville:        Optional[str] = ""
    experience:   Optional[str] = ""
    competences:  Optional[str] = ""
    email:        Optional[str] = ""

class ScoreDetail(BaseModel):
    score_global:      float          # Score composite final (0-100)
    score_semantique:  float          # Score similarité sémantique
    score_competences: float          # Score correspondance compétences
    score_experience:  float          # Score expérience
    score_localisation:float          # Score localisation
    competences_trouvees: list[str]   # Compétences requises trouvées
    competences_manquantes: list[str] # Compétences requises manquantes
    explication:       str            # Explication textuelle du calcul
    niveau_match:      str            # "Excellent" | "Bon" | "Moyen" | "Faible"

class ResultatCandidat(BaseModel):
    id:           str
    nom:          str
    email:        str
    ville:        str
    experience:   str
    competences:  str
    apercu:       str
    scoring:      ScoreDetail
    analyse_ia:   Optional[str] = ""  # Analyse DeepSeek individuelle

class MatchRequest(BaseModel):
    query:         str
    cvs:           list[CVItem]
    score_min:     Optional[float] = 0
    avec_analyse:  Optional[bool] = True  # Activer analyse DeepSeek

class MatchResponse(BaseModel):
    resultats:    list[ResultatCandidat]
    total:        int
    query:        str
    meilleur:     Optional[ResultatCandidat] = None
    resume_ia:    Optional[str] = ""
    methodologie: dict  # Explication de la méthode de scoring

class CompareRequest(BaseModel):
    query:    str                    # Poste/critères recherchés
    cvs:      list[CVItem]           # CVs à comparer (2 à 10)
    top_n:    Optional[int] = 3      # Nombre de finalistes

class CompareResponse(BaseModel):
    meilleur:          ResultatCandidat
    classement:        list[ResultatCandidat]
    analyse_comparative: str          # Analyse détaillée DeepSeek
    justification:     str            # Pourquoi ce candidat est le meilleur
    tableau_comparatif: list[dict]   # Tableau forces/faiblesses

class AgentRequest(BaseModel):
    message:       str
    cvs:           Optional[list[CVItem]] = []
    historique:    Optional[list[dict]] = []
    nb_candidats:  Optional[int] = 0
    stats:         Optional[dict] = {}

class AgentResponse(BaseModel):
    reponse:        str
    action:         str
    resultats:      Optional[list[dict]] = []
    resume:         Optional[str] = ""
    query_extraite: Optional[str] = ""

class ExtractRequest(BaseModel):
    fichier_base64: str
    nom_fichier:    str


def extraire_competences(texte: str) -> list[str]:
    """Normalise et extrait les compétences d'un texte."""
    if not texte:
        return []
    comps = re.split(r'[,;/\n\|•·]', texte.lower())
    return [c.strip() for c in comps if len(c.strip()) > 1]

def match_competence(comp_requise: str, comp_candidat: str) -> bool:
    """Vérifie si une compétence correspond (exact ou partiel)."""
    c1 = comp_requise.lower().strip()
    c2 = comp_candidat.lower().strip()
    if c1 == c2: return True
    if c1 in c2 or c2 in c1: return True
    # Alias courants
    alias = {
        "js": "javascript", "py": "python", "rb": "ruby",
        "ts": "typescript", "node": "nodejs", "react": "reactjs",
        "vue": "vuejs", "pg": "postgresql", "mongo": "mongodb",
        "ml": "machine learning", "dl": "deep learning",
        "bd": "base de données", "db": "database",
    }
    c1n = alias.get(c1, c1)
    c2n = alias.get(c2, c2)
    return c1n == c2n or c1n in c2n or c2n in c1n

def scorer_competences(query_comps: list[str], cv_comps: list[str], cv_texte: str) -> tuple[float, list, list]:
    """
    Score compétences (0-100).
    Retourne: (score, trouvées, manquantes)
    """
    if not query_comps:
        return 50.0, [], []

    trouvees   = []
    manquantes = []
    texte_lower = (cv_texte or "").lower()

    for qc in query_comps:
        trouve = False
        # Chercher dans les compétences déclarées
        for cc in cv_comps:
            if match_competence(qc, cc):
                trouve = True
                break
        # Chercher dans le texte complet
        if not trouve and qc.lower() in texte_lower:
            trouve = True

        if trouve:
            trouvees.append(qc)
        else:
            manquantes.append(qc)

    score = (len(trouvees) / len(query_comps)) * 100
    return round(score, 1), trouvees, manquantes

def parser_annees_experience(texte_exp: str) -> float:
    """Extrait le nombre d'années d'expérience d'un texte."""
    if not texte_exp:
        return 0.0
    t = texte_exp.lower()
    # "moins d'1 an" → 0.5
    if "moins" in t or "débutant" in t or "junior" in t or "stage" in t:
        return 0.5
    # Chercher un nombre
    nums = re.findall(r'(\d+\.?\d*)', t)
    if nums:
        n = float(nums[0])
        # "+5 ans" → 5.5 (bonus)
        if "+" in t or "plus" in t:
            n += 0.5
        return n
    return 1.0

def scorer_experience(query: str, cv_experience: str) -> float:
    """
    Score expérience (0-100).
    Compare le niveau demandé avec l'expérience du candidat.
    """
    q = query.lower()
    annees_cv = parser_annees_experience(cv_experience)

    # Détecter le niveau demandé dans la requête
    annees_demandees = 0.0
    nums = re.findall(r'(\d+\.?\d*)\s*(?:ans?|an)', q)
    if nums:
        annees_demandees = float(nums[0])
    elif any(m in q for m in SENIOR_MOTS):
        annees_demandees = 5.0
    elif any(m in q for m in JUNIOR_MOTS):
        annees_demandees = 1.0
    else:
        annees_demandees = 2.0  # Par défaut

    if annees_demandees == 0:
        return 75.0  # Pas d'exigence précise → score neutre

    ratio = annees_cv / annees_demandees
    if ratio >= 1.0:
        # Candidat a suffisamment ou plus d'expérience
        return min(100.0, 70.0 + (ratio - 1.0) * 15)
    else:
        # Candidat manque d'expérience
        return round(ratio * 70.0, 1)

def scorer_localisation(query: str, cv_ville: str) -> float:
    """Score localisation (0-100)."""
    if not cv_ville:
        return 30.0
    q = query.lower()
    v = cv_ville.lower().strip()
    # Correspondance exacte
    if v in q or q in v:
        return 100.0
    # Villes proches connues (Abidjan = Côte d'Ivoire)
    villes_ci = ["abidjan", "bouaké", "yamoussoukro", "daloa", "san-pédro", "korhogo"]
    if any(vc in q for vc in villes_ci) and v in villes_ci:
        return 60.0
    # Pas de mention de ville dans la requête
    if not any(vc in q for vc in villes_ci + ["paris", "dakar", "bamako", "lomé", "accra"]):
        return 70.0  # Pas d'exigence de localisation
    return 20.0

def calculer_score_composite(
    query: str,
    cv: CVItem,
    score_semantique: float,
    query_competences: list[str]
) -> ScoreDetail:
    """
    Calcule le score composite multicritères et génère l'explication.
    """
    cv_comps = extraire_competences(cv.competences)
    texte_complet = f"{cv.texte} {cv.competences} {cv.experience}".strip()

    # Scores individuels
    s_semantique   = round(score_semantique * 100, 1)
    s_competences, trouvees, manquantes = scorer_competences(query_competences, cv_comps, texte_complet)
    s_experience   = scorer_experience(query, cv.experience or "")
    s_localisation = scorer_localisation(query, cv.ville or "")

    # Score composite pondéré
    score_global = (
        s_semantique   * POIDS["semantique"]   +
        s_competences  * POIDS["competences"]  +
        s_experience   * POIDS["experience"]   +
        s_localisation * POIDS["localisation"]
    )
    score_global = round(score_global, 1)

    # Niveau de match
    if score_global >= 80:
        niveau = "Excellent"
    elif score_global >= 65:
        niveau = "Bon"
    elif score_global >= 45:
        niveau = "Moyen"
    else:
        niveau = "Faible"

    # Explication du calcul
    explication = (
        f"Score composite = "
        f"Sémantique({s_semantique:.0f}×{int(POIDS['semantique']*100)}%) + "
        f"Compétences({s_competences:.0f}×{int(POIDS['competences']*100)}%) + "
        f"Expérience({s_experience:.0f}×{int(POIDS['experience']*100)}%) + "
        f"Localisation({s_localisation:.0f}×{int(POIDS['localisation']*100)}%) "
        f"= {score_global:.1f}/100. "
    )
    if trouvees:
        explication += f"Compétences requises trouvées : {', '.join(trouvees)}. "
    if manquantes:
        explication += f"Manquantes : {', '.join(manquantes)}."

    return ScoreDetail(
        score_global=score_global,
        score_semantique=s_semantique,
        score_competences=s_competences,
        score_experience=s_experience,
        score_localisation=s_localisation,
        competences_trouvees=trouvees,
        competences_manquantes=manquantes,
        explication=explication,
        niveau_match=niveau,
    )

def matching_intelligent(query: str, cvs: list[CVItem], score_min: float = 0) -> list[ResultatCandidat]:
    """
    Matching multicritères complet :
    1. Encoding sémantique vectoriel
    2. Scoring composite pondéré
    3. Tri et filtrage
    4. Explication détaillée du scoring pour chaque candidat
    5. si la requête n'est pas dans la base de données ne pas procéder au matching et afficher aucun profil trouvé.
    """
    if not cvs:
        return []

    model = get_model()

    # Extraire les compétences de la requête
    query_competences = extraire_competences(query)

    # Textes enrichis pour l'embedding
    textes_cvs = []
    for cv in cvs:
        enrichi = f"{cv.texte or ''} {cv.competences or ''} {cv.experience or ''} {cv.ville or ''}"
        textes_cvs.append(enrichi.strip() or "profil vide")

    # Encodage vectoriel
    embeddings   = model.encode([query] + textes_cvs)
    scores_cosine = cosine_similarity([embeddings[0]], embeddings[1:])[0]

    resultats = []
    for i, cv in enumerate(cvs):
        scoring = calculer_score_composite(query, cv, float(scores_cosine[i]), query_competences)

        if scoring.score_global >= score_min:
            resultats.append(ResultatCandidat(
                id=cv.id, nom=cv.nom, email=cv.email or "",
                ville=cv.ville or "", experience=cv.experience or "",
                competences=cv.competences or "",
                apercu=(cv.texte or "")[:200].replace("\n", " ").strip(),
                scoring=scoring,
                analyse_ia="",
            ))

    return sorted(resultats, key=lambda x: x.scoring.score_global, reverse=True)


async def deepseek(messages: list[dict], temp: float = 0.7, max_tok: int = 1200) -> str:
    if not DEEPSEEK_KEY:
        return " Clé DEEPSEEK_API_KEY manquante."
    headers = {"Authorization": f"Bearer {DEEPSEEK_KEY}", "Content-Type": "application/json"}
    payload = {"model": DEEPSEEK_MODEL, "messages": messages, "temperature": temp, "max_tokens": max_tok, "stream": False}
    async with httpx.AsyncClient(timeout=45.0) as client:
        resp = await client.post(DEEPSEEK_URL, headers=headers, json=payload)
        resp.raise_for_status()
        return resp.json()["choices"][0]["message"]["content"].strip()

def _profil_str(r: ResultatCandidat) -> str:
    s = r.scoring
    return (
        f"• {r.nom} | {r.ville or '—'} | {r.experience or '—'} | "
        f"Score: {s.score_global}% ({s.niveau_match}) | "
        f"Sémantique: {s.score_semantique}% | Compétences: {s.score_competences}% | "
        f"Expérience: {s.score_experience}% | Localisation: {s.score_localisation}% | "
        f"Compétences trouvées: {', '.join(s.competences_trouvees) or '—'} | "
        f"Manquantes: {', '.join(s.competences_manquantes) or 'aucune'}"
    )

async def analyser_candidat_deepseek(query: str, r: ResultatCandidat) -> str:
    """Analyse individuelle DeepSeek d'un candidat."""
    s = r.scoring
    prompt = f"""Analyse ce candidat pour le poste : "{query}"

Candidat : {r.nom}
Score global : {s.score_global}/100 ({s.niveau_match})
Scores détaillés :
- Sémantique : {s.score_semantique}/100
- Compétences : {s.score_competences}/100
- Expérience : {s.score_experience}/100
- Localisation : {s.score_localisation}/100
Compétences trouvées : {', '.join(s.competences_trouvees) or 'aucune'}
Compétences manquantes : {', '.join(s.competences_manquantes) or 'aucune'}

En 2-3 phrases, explique les points forts et les lacunes de ce candidat pour ce poste. Sois factuel et utile pour le recruteur. Réponds en français."""

    msgs = [
        {"role": "system", "content": "Tu es un expert RH analysant des candidatures. Sois concis, précis et utile."},
        {"role": "user", "content": prompt}
    ]
    return await deepseek(msgs, temp=0.5, max_tok=250)

async def generer_comparaison_deepseek(query: str, classement: list[ResultatCandidat]) -> tuple[str, str, list[dict]]:
    """
    Génère l'analyse comparative complète DeepSeek.
    Retourne : (analyse_comparative, justification, tableau)
    """
    profils = "\n".join(_profil_str(r) for r in classement)
    meilleur = classement[0]

    prompt = f"""Tu es un expert RH senior. Compare ces {len(classement)} candidats pour le poste : "{query}"

SCORES CALCULÉS PAR L'IA (sentence-transformers + multicritères) :
{profils}

Génère une analyse structurée en JSON avec exactement ce format :
{{
  "analyse_comparative": "Analyse détaillée (200-300 mots) comparant les candidats sur leurs forces, faiblesses, adéquation au poste et potentiel",
  "justification_meilleur": "Justification en 3-5 phrases précises de pourquoi {meilleur.nom} est le meilleur candidat avec des arguments factuels basés sur les scores",
  "tableau": [
    {{
      "nom": "Nom du candidat",
      "score": 00.0,
      "forces": ["force 1", "force 2", "force 3"],
      "faiblesses": ["faiblesse 1", "faiblesse 2"],
      "recommandation": "Recommandation courte",
      "verdict": "À retenir" | "Intéressant" | "À écarter"
    }}
  ],
  "conseil_final": "Conseil stratégique au recruteur en 2-3 phrases"
}}

Réponds UNIQUEMENT avec le JSON, sans texte avant ni après."""

    msgs = [
        {"role": "system", "content": "Tu es un expert RH produisant des analyses de recrutement en JSON structuré. Ne réponds qu'avec du JSON valide."},
        {"role": "user", "content": prompt}
    ]

    raw = await deepseek(msgs, temp=0.4, max_tok=1500)

    # Parser le JSON
    try:
        m = re.search(r'\{.*\}', raw, re.DOTALL)
        if m:
            data = json.loads(m.group())
            return (
                data.get("analyse_comparative", "") + "\n\n💡 " + data.get("conseil_final", ""),
                data.get("justification_meilleur", ""),
                data.get("tableau", [])
            )
    except Exception:
        pass

    # Fallback si JSON invalide
    return raw, f"{meilleur.nom} obtient le meilleur score composite ({meilleur.scoring.score_global}%).", []


async def agent_ia(req: AgentRequest) -> AgentResponse:
    stats_txt = json.dumps(req.stats or {}, ensure_ascii=False)
    system_prompt = f"""Tu es l'agent IA expert de CVMatch IA, plateforme de recrutement en Afrique francophone.

Tu combines :
1. MOTEUR DE MATCHING EXPERT : scoring multicritères (sémantique 40% + compétences 30% + expérience 20% + localisation 10%)
2. ASSISTANT CONVERSATIONNEL : réponses précises et utiles aux recruteurs (questions sur les candidats, conseils, méthodologie et  si la requête n'est pas dans la base de données ne pas procéder au matching et afficher aucun profil trouvé.)
3. ANALYSTE RH : comparaison et justification des candidats
4. CONSEILLER STRATÉGIQUE : conseils personnalisés pour optimiser le recrutement
5. CONSULTANT TACTIQUE : soutien dans la définition des profils et les processus de recrutement
6.RECHERCHE DE CANDIDATS : recherche intelligente dans les CVs fournis et aussi dans ta base les dossiers UPLOADS (si accès autorisé)


Plateforme : {req.nb_candidats} candidats disponibles | Stats : {stats_txt}

Réponds avec ce JSON :
{{
  "action": "search" | "compare" | "chat" | "conseil",
  "query_matching": "critères extraits pour le moteur vectoriel (si search/compare)",
  "score_min": 0,
  "reponse_directe": "ta réponse naturelle"
}}

Règles :
- "search" → le recruteur cherche des candidats
- "compare" → il veut comparer explicitement (meilleur, classement)
- "chat" → question générale
- "conseil" → conseil RH

Réponds en français."""

    messages = [{"role": "system", "content": system_prompt}]
    for msg in (req.historique or [])[-12:]:
        messages.append({"role": msg.get("role","user"), "content": msg.get("content","")})
    messages.append({"role": "user", "content": req.message})

    try:
        raw = await deepseek(messages, temp=0.3, max_tok=400)
    except Exception as e:
        return AgentResponse(reponse=f"Erreur DeepSeek : {e}", action="error")

    # Parser l'intention
    intention = {}
    try:
        m = re.search(r'\{.*\}', raw, re.DOTALL)
        if m:
            intention = json.loads(m.group())
    except Exception:
        intention = {"action": "chat", "reponse_directe": raw, "query_matching": None, "score_min": 0}

    action         = intention.get("action", "chat")
    query_matching = intention.get("query_matching") or ""
    score_min      = float(intention.get("score_min") or 0)
    reponse        = intention.get("reponse_directe") or ""

    resultats_dict = []

    if action in ("search", "compare") and query_matching and req.cvs:
        # Matching multicritères
        resultats = matching_intelligent(query_matching, req.cvs, score_min)

        if resultats:
            # Analyse DeepSeek des top 3
            if DEEPSEEK_KEY and len(resultats) >= 1:
                top = resultats[:min(3, len(resultats))]

                if action == "compare" or "compar" in req.message.lower() or "meilleur" in req.message.lower():
                    # Comparaison détaillée
                    _, justification, tableau = await generer_comparaison_deepseek(query_matching, top)
                    meilleur = top[0]
                    reponse = (
                        f" **{meilleur.nom}** est le meilleur candidat avec **{meilleur.scoring.score_global}%** "
                        f"({meilleur.scoring.niveau_match}).\n\n"
                        f"**Justification :** {justification}\n\n"
                        f"J'ai analysé {len(resultats)} candidat(s) avec mon système de scoring multicritères "
                        f"(sémantique 40% + compétences 30% + expérience 20% + localisation 10%)."
                    )
                else:
                    # Présentation des résultats
                    top_str = "\n".join([
                        f"#{i+1} {r.nom} — {r.scoring.score_global}% ({r.scoring.niveau_match}) | "
                        f"Compétences: {r.scoring.score_competences}% | Exp: {r.scoring.score_experience}%"
                        for i, r in enumerate(top)
                    ])
                    analyse_msg = [
                        {"role": "system", "content": "Tu es un agent RH. Présente ces résultats de recherche naturellement en français. Max 150 mots."},
                        {"role": "user", "content": f"Poste : {req.message}\nRésultats top {len(top)} (sur {len(resultats)} trouvés) :\n{top_str}"}
                    ]
                    try:
                        reponse = await deepseek(analyse_msg, temp=0.7, max_tok=300)
                    except Exception:
                        reponse = f"J'ai trouvé {len(resultats)} candidat(s). Le meilleur est {top[0].nom} avec {top[0].scoring.score_global}%."

            resultats_dict = [
                {
                    "id": r.id, "nom": r.nom, "email": r.email,
                    "ville": r.ville, "experience": r.experience,
                    "competences": r.competences, "apercu": r.apercu,
                    "score": r.scoring.score_global,
                    "niveau_match": r.scoring.niveau_match,
                    "score_semantique": r.scoring.score_semantique,
                    "score_competences": r.scoring.score_competences,
                    "score_experience": r.scoring.score_experience,
                    "score_localisation": r.scoring.score_localisation,
                    "competences_trouvees": r.scoring.competences_trouvees,
                    "competences_manquantes": r.scoring.competences_manquantes,
                    "explication": r.scoring.explication,
                } for r in resultats
            ]
        else:
            reponse = "Aucun candidat trouvé pour cette recherche. ."

    resume = f"{len(resultats_dict)} candidat(s) · Meilleur: {resultats_dict[0]['score']}%" if resultats_dict else ""

    return AgentResponse(
        reponse=reponse,
        action=action,
        resultats=resultats_dict,
        resume=resume,
        query_extraite=query_matching,
    )

# ROUTES API

@app.get("/")
def home():
    return {
        "service": "CVMatch IA — Agent Expert v4.0",
        "scoring": "multicritères (sémantique 40% + compétences 30% + expérience 20% + localisation 10%)",
        "modeles": {"matching": "all-MiniLM-L6-v2", "analyse": f"DeepSeek ({DEEPSEEK_MODEL})"},
        "deepseek": "actif" if DEEPSEEK_KEY else " manquant",
        "routes": ["/agent", "/match", "/compare", "/extract", "/health"]
    }

@app.get("/health")
def health():
    return {"status": "ok", "version": "4.0.0", "deepseek": bool(DEEPSEEK_KEY)}

@app.post("/agent", response_model=AgentResponse)
async def agent_endpoint(req: AgentRequest):
    """Agent CVmatch — gère tout automatiquement."""
    if not req.message.strip():
        raise HTTPException(400, "Message vide.")
    return await agent_ia(req)

@app.post("/match", response_model=MatchResponse)
async def match_endpoint(req: MatchRequest):
    """Matching multicritères avec scoring détaillé."""
    if not req.query.strip():
        raise HTTPException(400, "Requête vide.")
    if not req.cvs:
        raise HTTPException(400, "Aucun CV fourni.")

    resultats = matching_intelligent(req.query, req.cvs, req.score_min or 0)

    # Analyse DeepSeek des top 5
    if req.avec_analyse and DEEPSEEK_KEY:
        for r in resultats[:5]:
            try:
                r.analyse_ia = await analyser_candidat_deepseek(req.query, r)
            except Exception:
                r.analyse_ia = ""

    # Résumé global
    resume = ""
    if DEEPSEEK_KEY and resultats:
        top_str = " | ".join([f"{r.nom}({r.scoring.score_global}%)" for r in resultats[:3]])
        msgs = [
            {"role": "system", "content": "Résume en 2-3 phrases les résultats de matching pour le recruteur. Français, concis."},
            {"role": "user", "content": f"Recherche: {req.query} | Top 3: {top_str} | Total: {len(resultats)}"}
        ]
        try:
            resume = await deepseek(msgs, temp=0.6, max_tok=200)
        except Exception:
            resume = ""

    return MatchResponse(
        resultats=resultats,
        total=len(resultats),
        query=req.query,
        meilleur=resultats[0] if resultats else None,
        resume_ia=resume,
        methodologie={
            "description": "Scoring composite multicritères",
            "poids": POIDS,
            "modele_semantique": "sentence-transformers/all-MiniLM-L6-v2",
            "modele_analyse": DEEPSEEK_MODEL,
        }
    )

@app.post("/compare", response_model=CompareResponse)
async def compare_endpoint(req: CompareRequest):
    """Comparaison multi-CV avec justification détaillée."""
    if len(req.cvs) < 2:
        raise HTTPException(400, "Minimum 2 CVs requis pour la comparaison.")
    if len(req.cvs) > 10:
        raise HTTPException(400, "Maximum 10 CVs pour la comparaison.")

    # Scoring multicritères
    classement = matching_intelligent(req.query, req.cvs, 0)
    top_n      = classement[:min(req.top_n or 3, len(classement))]

    # Analyse comparative DeepSeek
    analyse, justification, tableau = await generer_comparaison_deepseek(req.query, top_n)

    # Analyse individuelle du meilleur
    if DEEPSEEK_KEY and top_n:
        top_n[0].analyse_ia = await analyser_candidat_deepseek(req.query, top_n[0])

    return CompareResponse(
        meilleur=top_n[0],
        classement=top_n,
        analyse_comparative=analyse,
        justification=justification,
        tableau_comparatif=tableau,
    )

@app.post("/extract")
def extract_cv(req: ExtractRequest):
    """Extrait le texte d'un CV en base64."""
    try:
        data = base64.b64decode(req.fichier_base64)
        nom  = req.nom_fichier.lower()
        if nom.endswith(".pdf") and PdfReader:
            reader = PdfReader(io.BytesIO(data))
            texte  = "\n".join(p.extract_text() or "" for p in reader.pages)
        elif nom.endswith(".docx") and python_docx:
            doc   = python_docx.Document(io.BytesIO(data))
            texte = "\n".join(p.text for p in doc.paragraphs)
        elif nom.endswith(".txt"):
            texte = data.decode("utf-8", errors="ignore")
        else:
            raise ValueError(f"Format non supporté : {req.nom_fichier}")
        return {"texte": texte, "nb_caracteres": len(texte), "apercu": texte[:300].replace("\n"," ").strip()}
    except Exception as e:
        raise HTTPException(400, f"Erreur extraction : {e}")

if __name__ == "__main__":
    uvicorn.run("app:app", host="0.0.0.0", port=7860, reload=False)
