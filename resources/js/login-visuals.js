const title = document.querySelector('[data-typewriter-title]');
const textElement = title?.querySelector('[data-typewriter-text]');
const description = document.querySelector('[data-typewriter-description]');

if (title instanceof HTMLElement && textElement instanceof HTMLElement && description instanceof HTMLElement) {
    const text = textElement.dataset.text ?? textElement.textContent ?? '';
    const characters = Array.from(text);
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let characterIndex = 0;
    let timeout;

    const showDescription = () => {
        description.classList.remove('is-pending');
        description.classList.add('is-visible');
        reducedMotion.removeEventListener('change', handleMotionPreferenceChange);
    };

    const finishTyping = () => {
        window.clearTimeout(timeout);
        textElement.textContent = text;
        title.classList.add('is-complete');
        showDescription();
    };

    const handleMotionPreferenceChange = (event) => {
        if (event.matches) {
            finishTyping();
        }
    };

    if (reducedMotion.matches) {
        finishTyping();
    } else {
        textElement.textContent = '';
        description.classList.add('is-pending');
        reducedMotion.addEventListener('change', handleMotionPreferenceChange);

        const typeNextCharacter = () => {
            textElement.textContent += characters[characterIndex];
            characterIndex += 1;

            if (characterIndex === characters.length) {
                title.classList.add('is-complete');
                timeout = window.setTimeout(showDescription, 250);

                return;
            }

            timeout = window.setTimeout(typeNextCharacter, 95);
        };

        // Begin typing as the hero finishes its entrance.
        timeout = window.setTimeout(typeNextCharacter, 1400);
    }
}
