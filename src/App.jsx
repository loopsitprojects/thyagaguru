import { useEffect, useRef, useState } from "react";

const STORAGE_KEY = "gifuru-profile";

const BUBBLE_COPY = {
  welcome: "Ready for a little gift magic? Let’s make your video.",
  details: "Think back to last year. What did the same person give you?",
  done: "Thank you for your details. I’ll take it from here!",
};

const STEPS = [
  { id: "welcome", label: "Welcome" },
  { id: "details", label: "Your details" },
  { id: "done", label: "Confirmation" },
];

const BASE = import.meta.env.BASE_URL;
const API_BASE = import.meta.env.VITE_API_BASE || `${BASE}api`;

function loadProfile() {
  try {
    const parsed = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? "null");
    if (typeof parsed?.id === "string" && typeof parsed?.name === "string") {
      return parsed;
    }
  } catch {
    return null;
  }
  return null;
}

function saveProfile(profile) {
  try {
    if (profile) {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(profile));
    } else {
      localStorage.removeItem(STORAGE_KEY);
    }
  } catch {
    // Ignore storage errors
  }
}

async function postJson(url, payload) {
  const response = await fetch(url, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(payload),
  });
  const result = await response.json();
  return { response, result };
}

export default function App() {
  const [stage, setStage] = useState("welcome");
  const [curtainState, setCurtainState] = useState("idle");
  const [profile, setProfile] = useState(null);
  const [visitorName, setVisitorName] = useState("");
  const [giftGiver, setGiftGiver] = useState("");
  const [previousGift, setPreviousGift] = useState("");
  const [reference, setReference] = useState("");
  const [soundOn, setSoundOn] = useState(true);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [signupError, setSignupError] = useState("");
  const [detailsError, setDetailsError] = useState("");

  const dialogRef = useRef(null);
  const headingRef = useRef(null);
  const createBtnRef = useRef(null);
  const sitarRef = useRef(null);
  const voiceRef = useRef(null);
  const registrationIdRef = useRef("");
  const requestIdRef = useRef("");
  const shouldFocusHeadingRef = useRef(false);
  const timersRef = useRef([]);

  useEffect(() => {
    return () => {
      timersRef.current.forEach(clearTimeout);
    };
  }, []);

  useEffect(() => {
    if (shouldFocusHeadingRef.current) {
      headingRef.current?.focus({ preventScroll: true });
    }
  }, [stage]);

  function stopAudio() {
    sitarRef.current?.pause();
    voiceRef.current?.pause();
  }

  function playAudio(includeVoice = false) {
    if (sitarRef.current) {
      sitarRef.current.volume = 0.23;
      sitarRef.current.muted = false;
      sitarRef.current.play().catch(() => setSoundOn(false));
    }
    if (includeVoice && voiceRef.current) {
      voiceRef.current.muted = false;
      voiceRef.current.currentTime = 0;
      voiceRef.current.play().catch(() => {});
    }
  }

  function handleToggleSound() {
    if (soundOn) {
      stopAudio();
      setSoundOn(false);
    } else {
      setSoundOn(true);
      playAudio(stage === "details");
    }
  }

  function transitionTo(nextStage) {
    if (curtainState !== "idle") return;

    if (nextStage === "details" && soundOn) {
      playAudio(true);
    } else if (nextStage !== "details") {
      stopAudio();
    }

    shouldFocusHeadingRef.current = true;

    if (window.location.hash) {
      window.history.replaceState(
        null,
        "",
        window.location.pathname + window.location.search
      );
    }

    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      setStage(nextStage);
      window.scrollTo(0, 0);
      return;
    }

    setCurtainState("closing");
    timersRef.current.push(
      setTimeout(() => {
        window.scrollTo(0, 0);
        setStage(nextStage);
        setCurtainState("opening");
        timersRef.current.push(
          setTimeout(() => {
            setCurtainState("idle");
          }, 680)
        );
      }, 620)
    );
  }

  function handleCreateClick() {
    const existing = profile ?? loadProfile();
    if (existing) {
      setProfile(existing);
      setVisitorName(existing.name);
      transitionTo("details");
      return;
    }
    setSignupError("");
    dialogRef.current?.showModal();
  }

  async function handleSignupSubmit(e) {
    e.preventDefault();
    if (isSubmitting) return;

    const formData = new FormData(e.currentTarget);
    const contact = String(formData.get("email") ?? "").trim();

    if (!contact) {
      setSignupError("Enter your phone number or email to continue.");
      return;
    }

    setSignupError("");
    setIsSubmitting(true);
    if (!registrationIdRef.current) {
      registrationIdRef.current = crypto.randomUUID();
    }

    try {
      const { response, result } = await postJson(`${API_BASE}/register.php`, {
        id: registrationIdRef.current,
        name: contact,
        email: contact,
      });

      if (!response.ok) {
        setSignupError(result.message ?? "We couldn’t save your sign-up. Try again.");
        return;
      }

      const nextProfile = { id: registrationIdRef.current, name: "" };
      setProfile(nextProfile);
      setVisitorName("");
      saveProfile(nextProfile);
      dialogRef.current?.close();
      transitionTo("details");
    } catch {
      setSignupError("We couldn’t connect. Please try again.");
    } finally {
      setIsSubmitting(false);
    }
  }

  async function handleDetailsSubmit(e) {
    e.preventDefault();
    if (isSubmitting || !profile) return;

    if (!visitorName.trim() || !giftGiver.trim() || !previousGift.trim()) {
      setDetailsError("Please fill in all fields to continue.");
      return;
    }

    setDetailsError("");
    setIsSubmitting(true);
    if (!requestIdRef.current) {
      requestIdRef.current = crypto.randomUUID();
    }

    try {
      const { response, result } = await postJson(`${API_BASE}/request.php`, {
        id: requestIdRef.current,
        registrationId: profile.id,
        name: visitorName.trim(),
        giftGiver: giftGiver.trim(),
        previousGift: previousGift.trim(),
      });

      if (response.status === 404) {
        saveProfile(null);
        setProfile(null);
        registrationIdRef.current = "";
        dialogRef.current?.showModal();
        setSignupError("Please sign up again. Your gift details are still here.");
      } else if (!response.ok || !result.reference) {
        setDetailsError(result.message ?? "We couldn’t save your request. Try again.");
      } else {
        setReference(result.reference);
        transitionTo("done");
      }
    } catch {
      setDetailsError("We couldn’t connect. Please try again.");
    } finally {
      setIsSubmitting(false);
    }
  }

  function handleBackToStart() {
    setGiftGiver("");
    setPreviousGift("");
    setReference("");
    setDetailsError("");
    requestIdRef.current = "";
    transitionTo("welcome");
  }

  const portraitSrc =
    stage === "welcome"
      ? `${BASE}media/gifuru-welcome.webp`
      : stage === "details"
        ? `${BASE}media/gifuru-details.webp`
        : `${BASE}media/gifuru-thanks.webp`;

  const portraitAlt =
    stage === "welcome"
      ? "Gift Guru meditating in his purple silk robe"
      : "Gift Guru smiling at the camera";

  const currentStepIndex = STEPS.findIndex((s) => s.id === stage);

  return (
    <>
      <header className="masthead">
        <span className="wordmark">
          <span className="brand-icon">
            <img src={`${BASE}favicon.svg`} alt="" />
          </span>{" "}
          Gifuru Slayer
        </span>
        <button
          className="sound"
          type="button"
          aria-pressed={soundOn}
          onClick={handleToggleSound}
        >
          <span
            className={soundOn ? "sound-bars playing" : "sound-bars"}
            aria-hidden="true"
          >
            <i />
            <i />
            <i />
          </span>
          Sound {soundOn ? "on" : "off"}
        </button>
      </header>

      <main className="main">
        <section className={`stage ${stage}`} aria-labelledby="stage-title">
          <div className="stage-frame" aria-hidden="true" />
          <div className="stage-drape left" aria-hidden="true" />
          <div className="stage-drape right" aria-hidden="true" />
          <div className="stage-glow" aria-hidden="true" />

          <picture className="portrait" key={stage}>
            <img
              src={portraitSrc}
              alt={portraitAlt}
              onError={(e) => {
                if (!e.currentTarget.src.endsWith("/gifuru-welcome.webp")) {
                  e.currentTarget.src = `${BASE}media/gifuru-welcome.webp`;
                }
              }}
              fetchPriority={stage === "welcome" ? "high" : "auto"}
            />
          </picture>

          <div className="stage-heading">
            <div className="ornament" aria-hidden="true">
              <span />
            </div>
            {stage === "welcome" && <p className="intro">Welcome to the</p>}
            <h1 id="stage-title" tabIndex={-1} ref={headingRef}>
              {stage === "welcome"
                ? "Gifuru Slayer"
                : stage === "details"
                  ? "Enter your details"
                  : "Your request is in!"}
            </h1>
          </div>

          <aside className="bubble">
            <span className="bubble-name">Gift Guru</span>
            <p>{BUBBLE_COPY[stage]}</p>
          </aside>

          {stage === "welcome" && (
            <div className="stage-action">
              <button
                className="primary"
                type="button"
                ref={createBtnRef}
                onClick={handleCreateClick}
                disabled={curtainState !== "idle"}
              >
                Create my video
              </button>
            </div>
          )}

          {stage === "details" && (
            <div className="stage-action">
              <a className="scroll-link" href="#video-details">
                Scroll to the form <span aria-hidden="true">⌄</span>
              </a>
            </div>
          )}

          {stage === "done" && (
            <div className="stage-action thanks-action">
              <p>Please allow up to one day for your video.</p>
              <span className="reference" title={reference}>
                Request reference{" "}
                <strong>
                  {reference.replaceAll("-", "").slice(0, 12).toUpperCase()}
                </strong>
              </span>
            </div>
          )}
        </section>

        {stage === "details" && (
          <section
            className="form-card"
            id="video-details"
            aria-labelledby="form-heading"
          >
            <h2 id="form-heading">Tell Gifuru about last year</h2>
            <form onSubmit={handleDetailsSubmit}>
              <label htmlFor="visitor-name">
                Your name <span className="optional">({visitorName.length}/15)</span>
              </label>
              <input
                id="visitor-name"
                name="visitor-name"
                autoComplete="name"
                required
                maxLength={15}
                value={visitorName}
                onChange={(e) => setVisitorName(e.target.value)}
              />

              <label htmlFor="gift-giver">
                Who gave you the gift last year?{" "}
                <span className="optional">({giftGiver.length}/15)</span>
              </label>
              <input
                id="gift-giver"
                name="gift-giver"
                required
                maxLength={15}
                value={giftGiver}
                onChange={(e) => setGiftGiver(e.target.value)}
              />

              <label htmlFor="previous-gift">
                What was the gift?{" "}
                <span className="optional">({previousGift.length}/20)</span>
              </label>
              <input
                id="previous-gift"
                name="previous-gift"
                required
                maxLength={20}
                placeholder="A mug, a book…"
                value={previousGift}
                onChange={(e) => setPreviousGift(e.target.value)}
              />

              <p className="error" role="alert">
                {detailsError}
              </p>

              <button
                type="submit"
                className="primary"
                disabled={isSubmitting || curtainState !== "idle"}
              >
                {isSubmitting ? "Saving…" : "Continue"}
              </button>
            </form>
          </section>
        )}

        {stage === "done" && (
          <button
            className="home-link"
            type="button"
            onClick={handleBackToStart}
            disabled={curtainState !== "idle"}
          >
            Back to start
          </button>
        )}

        <ol className="steps" aria-label="Progress">
          {STEPS.map((step, index) => (
            <li
              key={step.id}
              aria-current={stage === step.id ? "step" : undefined}
            >
              <span
                aria-hidden="true"
                className={index <= currentStepIndex ? "visited" : ""}
              />
              {step.label}
            </li>
          ))}
        </ol>
      </main>

      <dialog
        ref={dialogRef}
        className="signup"
        aria-labelledby="signup-heading"
        onCancel={(e) => {
          if (isSubmitting) e.preventDefault();
        }}
        onClose={() => {
          if (stage === "welcome") {
            createBtnRef.current?.focus();
          }
        }}
      >
        <div className="signup-content">
          <button
            type="button"
            className="close"
            aria-label="Close sign-up"
            disabled={isSubmitting}
            onClick={() => dialogRef.current?.close()}
          >
            ×
          </button>
          <div className="ornament" aria-hidden="true">
            <span />
          </div>
          <h2 id="signup-heading">Sign up</h2>
          <p className="signup-note">First, share your phone number or email.</p>
          <form onSubmit={handleSignupSubmit}>
            <label htmlFor="signup-email">Phone number or email</label>
            <input
              id="signup-email"
              type="text"
              name="email"
              autoComplete="email"
              maxLength={254}
              required
              autoFocus
              placeholder="Phone number or email"
            />
            <p className="field-note">
              We’ll use this to contact you about your personalized video.
            </p>

            <p className="error" role="alert">
              {signupError}
            </p>

            <button type="submit" className="primary" disabled={isSubmitting}>
              {isSubmitting ? "Saving…" : "Continue"}
            </button>
          </form>
        </div>
      </dialog>

      <div className={`curtain-wipe ${curtainState}`} aria-hidden="true">
        <i />
        <i />
      </div>

      <audio ref={sitarRef} src={`${BASE}media/sitar.mp3`} preload="auto" loop muted={!soundOn} />
      <audio ref={voiceRef} src={`${BASE}media/gifuru-voice.mp3`} preload="auto" muted={!soundOn} />
    </>
  );
}
