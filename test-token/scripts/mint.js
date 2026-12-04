const { ethers, network } = require("hardhat");

async function main() {
  if (network.name !== "bscTestnet" || network.config.chainId !== 97) {
    throw new Error(
      "Refusing to mint: select the configured BSC Testnet (chain ID 97) network.",
    );
  }

  const actualNetwork = await ethers.provider.getNetwork();
  if (actualNetwork.chainId !== 97n) {
    throw new Error(
      `Refusing to mint: RPC reports chain ID ${actualNetwork.chainId}, expected 97.`,
    );
  }

  const contractAddress = process.env.TEST_TOKEN_CONTRACT_ADDRESS;
  const recipient = process.env.TEST_TOKEN_RECIPIENT;
  const mintAmount = process.env.TEST_TOKEN_MINT_AMOUNT;

  if (!ethers.isAddress(contractAddress || "")) {
    throw new Error("Set TEST_TOKEN_CONTRACT_ADDRESS to the deployed test-token address.");
  }
  if (!ethers.isAddress(recipient || "")) {
    throw new Error("Set TEST_TOKEN_RECIPIENT to a valid BSC Testnet address.");
  }
  if (!mintAmount || !/^\d+(\.\d{1,18})?$/.test(mintAmount)) {
    throw new Error("TEST_TOKEN_MINT_AMOUNT must be a positive amount with up to 18 decimals.");
  }

  const [signer] = await ethers.getSigners();
  if (!signer) {
    throw new Error("Set BSC_TESTNET_DEPLOYER_PRIVATE_KEY for the test-token owner.");
  }

  const code = await ethers.provider.getCode(contractAddress);
  if (code === "0x") {
    throw new Error("No contract bytecode exists at TEST_TOKEN_CONTRACT_ADDRESS.");
  }

  const token = await ethers.getContractAt("ClipyPayTestUSDT", contractAddress, signer);
  if ((await token.name()) !== "ClipyPay Test USDT" || (await token.symbol()) !== "cUSDT") {
    throw new Error("The configured address is not a ClipyPay Test USDT contract.");
  }

  const owner = await token.owner();
  if (owner.toLowerCase() !== signer.address.toLowerCase()) {
    throw new Error("The configured testnet account is not the token owner.");
  }

  const amount = ethers.parseUnits(mintAmount, 18);
  if (amount === 0n) {
    throw new Error("TEST_TOKEN_MINT_AMOUNT must be greater than zero.");
  }

  const transaction = await token.mint(recipient, amount);
  const receipt = await transaction.wait();

  console.log("Minted", mintAmount, "cUSDT to", recipient);
  console.log("Transaction:", receipt.hash);
  console.log("This unofficial test token is not official USDT.");
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
