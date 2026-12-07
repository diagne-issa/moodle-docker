const renderMermaidDiagrams = async () => {
  mermaid.initialize({
    startOnLoad: false,
    securityLevel: "strict",
  });

  const diagrams = Array.from(
    document.querySelectorAll(".mermaid-source"),
    (diagram, index) => ({
      diagram,
      id: `urdfs-data-model-${index}`,
      source: diagram.querySelector("code")?.textContent ?? diagram.textContent,
    }),
  );

  await Promise.all(
    diagrams.map(async ({ diagram, id, source }) => {
      const { svg, bindFunctions } = await mermaid.render(id, source);
      const renderedDiagram = document.createElement("div");
      renderedDiagram.className = "mermaid";
      renderedDiagram.innerHTML = svg;
      diagram.replaceWith(renderedDiagram);
      bindFunctions?.(renderedDiagram);
    }),
  );
};

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", renderMermaidDiagrams, {
    once: true,
  });
} else {
  renderMermaidDiagrams();
}
